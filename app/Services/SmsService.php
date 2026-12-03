<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Throwable;

class SmsService
{
    public function __construct(private readonly ?BaseConnection $connection = null)
    {
    }

    private function db(): BaseConnection
    {
        return $this->connection ?? db_connect();
    }

    public function enqueue(int $userId, ?int $orderId, string $event, string $message): void
    {
        // Coming soon: never queue SMS until explicitly released via SMS_ENABLED.
        if (! config(\Config\Sms::class)->enabled) return;
        $db = $this->db();
        $enabled = $db->table('settings')->where('setting_key', 'sms_order_notifications')->get()->getRow('setting_value');
        if ((string) ($enabled ?? '0') !== '1') return;
        // Enqueued inside the calling order transaction; the unique key prevents duplicate events.
        $db->table('sms_outbox')->ignore(true)->insert([
            'user_id' => $userId, 'order_id' => $orderId,
            'event' => mb_substr($event, 0, 40), 'message' => mb_substr($message, 0, 480),
            'status' => 'queued', 'attempts' => 0, 'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function flush(int $limit = 5): array
    {
        $stats = ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'rate_limited' => 0, 'unconfirmed' => 0, 'blocked_reason' => null];
        // Preserve any existing queued rows while SMS is disabled.
        $config = config(\Config\Sms::class);
        if (! $config->enabled) {
            $stats['blocked_reason'] = 'SMS service is disabled.';
            return $stats;
        }
        if (($configurationError = self::configurationError($config)) !== null) {
            $stats['blocked_reason'] = $configurationError;
            return $stats;
        }
        $db = $this->db();
        // Do not send messages before the reporting migration is installed: a failed
        // attempt insert after sending would leave the outbox queued and risk duplicates.
        if (! $db->tableExists('sms_dispatch_attempts')) {
            throw new \RuntimeException('SMS reporting migration is required before dispatch.');
        }
        // Prevent overlapping HTTP senders, without holding a database transaction over the request.
        $lock = (int) $db->query("SELECT GET_LOCK('cafeteria.sms-dispatch',0) held")->getRow('held');
        if ($lock !== 1) {
            $stats['blocked_reason'] = 'Another SMS dispatcher is running. Try again shortly.';
            return $stats;
        }
        try {
            // Enforce the provider interval across separate web and CLI requests.
            $last = $db->table('sms_dispatch_attempts')->select('attempted_at,outcome')
                ->where('api_attempted', 1)->orderBy('id', 'DESC')->limit(1)->get()->getRowArray();
            if ($last) {
                $interval = $last['outcome'] === 'rate_limited' ? 60 : 10;
                if (strtotime($last['attempted_at']) + $interval > time()) {
                    $stats['blocked_reason'] = 'Provider cooldown is active. Queued messages will be retried by the next dispatch.';
                    return $stats;
                }
            }
            // Give fresh notifications a chance before retrying older failures. A
            // recorded attempt needs a minute of backoff before the same row is retried.
            $rows = $db->table('sms_outbox s')->select('s.*')
                ->where('s.status', 'queued')->where('s.attempts <', 3)
                ->where('NOT EXISTS (SELECT 1 FROM sms_dispatch_attempts a WHERE a.sms_outbox_id = s.id AND a.attempted_at > ' . $db->escape(date('Y-m-d H:i:s', time() - 60)) . ')', null, false)
                ->orderBy('s.attempts', 'ASC')->orderBy('s.id', 'ASC')
                ->limit(max(1, min(is_cli() ? 100 : 1, $limit)))->get()->getResultArray();
            foreach ($rows as $index => $row) {
                $sendAttempted = false;
                $outcome = 'failed';
                $changes = [];
                $httpCode = null;
                $providerMessageId = null;
                $attemptedAt = date('Y-m-d H:i:s');
                $claimed = false;
                $stage = 'order';
                try {
                    // Do not send a stale pickup/delivery notice for an order that
                    // already progressed or was cancelled while the queue was down.
                    $order = $row['order_id'] === null ? null : $db->table('orders')->select('status,customer_id')->where('id', (int) $row['order_id'])->get()->getRowArray();
                    $validStatuses = match ($row['event']) {
                        'confirmed' => ['confirmed', 'preparing'],
                        'ready_for_pickup' => ['ready_for_pickup'],
                        'ready_for_delivery' => ['ready_for_delivery'],
                        default => null,
                    };
                    if ($validStatuses !== null && (! $order || (int) $order['customer_id'] !== (int) $row['user_id'] || ! in_array($order['status'], $validStatuses, true))) {
                        $outcome = 'skipped';
                        $changes['last_error'] = 'Order notification is no longer current; stale SMS not sent.';
                    } else {
                        $stage = 'phone';
                        $user = $db->table('users')->select('phone')->where('id', (int) $row['user_id'])->get()->getRowArray();
                        $phone = self::normalizePhone(FieldEncryption::open($user['phone'] ?? null));
                        if ($phone === null) {
                            $outcome = 'skipped';
                            $changes['last_error'] = 'No valid PH mobile number; update the customer profile.';
                        } else {
                            // Persist a conservative claim before the external side effect.
                            // If the process crashes after sending, it must not resend blindly.
                            $stage = 'claim';
                            if (! $db->table('sms_outbox')->where('id', (int) $row['id'])->where('status', 'queued')->update([
                                'status' => 'unconfirmed', 'last_error' => 'Dispatch started; no final response recorded. Check provider history before retrying.',
                            ]) || $db->affectedRows() !== 1) {
                                throw new \RuntimeException('Could not claim SMS row.');
                            }
                            $claimed = true;
                            $stage = 'transport';
                            $sendAttempted = true;
                            $result = $this->sendViaSmsApiPh($row, $phone, $config);
                            $outcome = $result['outcome'];
                            $httpCode = $result['http_code'];
                            $providerMessageId = $result['provider_message_id'];
                            $changes['last_error'] = $result['error'];
                            if ($outcome === 'sent') {
                                // The gateway accepted the message; final handset delivery is not guaranteed.
                                $changes['provider_message_id'] = $result['provider_message_id'];
                                $changes['sent_at'] = date('Y-m-d H:i:s');
                            }
                        }
                    }
                } catch (Throwable $exception) {
                    // Never store provider credentials, phone numbers, or response bodies in error logs.
                    $outcome = $sendAttempted ? 'unconfirmed' : 'failed';
                    $changes['last_error'] = $sendAttempted
                        ? 'No reliable API response (connection or timeout error); acceptance unknown. Automatic retry paused to avoid duplicate SMS.'
                        : match ($stage) {
                            'phone' => 'Could not read customer phone; check the original encryption key and database access.',
                            'claim' => 'Could not claim SMS outbox row; check database permissions and migration.',
                            default => 'Could not read order details before dispatch; check database access.',
                        };
                    log_message('error', 'SMS dispatch failed for outbox row {id}', ['id' => (int) $row['id']]);
                }

                try {
                    $db->transBegin();
                    $locked = $db->query('SELECT id,status,attempts FROM sms_outbox WHERE id=? FOR UPDATE', [(int) $row['id']])->getRowArray();
                    if ($locked && $locked['status'] === ($claimed ? 'unconfirmed' : 'queued')) {
                        $attempts = (int) $locked['attempts'] + (in_array($outcome, ['skipped', 'rate_limited'], true) ? 0 : 1);
                        $changes['attempts'] = $attempts;
                        $changes['status'] = match ($outcome) {
                            'sent', 'skipped', 'unconfirmed' => $outcome,
                            'rate_limited' => 'queued',
                            default => $attempts >= 3 ? 'failed' : 'queued',
                        };
                        $db->table('sms_outbox')->where('id', $locked['id'])->update($changes);
                        // Keep every result, including failures that will be retried and rate limits.
                        $db->table('sms_dispatch_attempts')->insert([
                            'sms_outbox_id' => (int) $row['id'],
                            'attempted_at' => $attemptedAt,
                            'outcome' => $outcome,
                            'api_attempted' => $sendAttempted ? 1 : 0,
                            'http_status' => $httpCode,
                            'provider_message_id' => $providerMessageId,
                            'error_reason' => $changes['last_error'] ?? null,
                        ]);
                        if (! $db->transStatus()) throw new \RuntimeException('Could not update SMS outbox row.');
                        $db->transCommit();
                        $stats[$outcome]++;
                    } else {
                        $db->transCommit();
                    }
                } catch (Throwable $exception) {
                    $db->transRollback();
                    $stats[$claimed ? 'unconfirmed' : 'failed']++;
                    $stats['blocked_reason'] = 'Could not save the SMS result. Check database connectivity and provider history before retrying.';
                    log_message('error', 'SMS outbox update failed for row {id}', ['id' => (int) $row['id']]);
                    break;
                }

                if ($outcome === 'rate_limited' || in_array($httpCode, [401, 403, 404, 402], true)) break;
                if ($sendAttempted && $index < count($rows) - 1 && is_cli()) sleep(10);
            }
        } finally {
            $db->query("SELECT RELEASE_LOCK('cafeteria.sms-dispatch')");
        }
        return $stats;
    }

    private function sendViaSmsApiPh(array $row, string $phone, \Config\Sms $config): array
    {
        // A fresh cURL handle prevents shared HTTP options from leaking between
        // unrelated requests, and exposes stable transport error codes without
        // persisting raw responses, phone numbers, API keys or exception text.
        $curl = curl_init($config->endpoint);
        if ($curl === false) {
            return ['outcome' => 'failed', 'provider_message_id' => null, 'error' => 'Unable to initialise PHP cURL.', 'http_code' => null];
        }
        try {
            $body = json_encode(['recipient' => '+63' . substr($phone, 1), 'message' => $row['message']], JSON_THROW_ON_ERROR);
            if (! curl_setopt_array($curl, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => ['x-api-key: ' . $config->apiKey, 'Content-Type: application/json', 'Accept: application/json'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_CONNECTTIMEOUT => min(15, $config->timeout),
                CURLOPT_TIMEOUT => $config->timeout,
            ])) {
                return ['outcome' => 'failed', 'provider_message_id' => null, 'error' => 'Unable to configure the SMS HTTPS request.', 'http_code' => null];
            }
            $response = curl_exec($curl);
            $errno = curl_errno($curl);
            $httpCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        } finally {
            curl_close($curl);
        }
        if ($response === false || $errno !== 0) {
            $reason = match ($errno) {
                5, 6 => 'DNS resolution failed; check server DNS and SMS endpoint.',
                7 => 'Could not connect to SMS API PH; check outbound HTTPS and provider availability.',
                35 => 'TLS handshake failed; check the server TLS configuration.',
                51, 60, 77 => 'TLS certificate verification failed; check the server CA certificates.',
                28 => 'Provider request timed out; acceptance unknown, automatic retry paused.',
                default => 'Transport interrupted; acceptance unknown, automatic retry paused.',
            };
            return ['outcome' => in_array($errno, [5, 6, 7, 35, 51, 60, 77], true) && $httpCode === 0 ? 'failed' : 'unconfirmed',
                'provider_message_id' => null, 'error' => $reason . ' (cURL ' . $errno . ')', 'http_code' => $httpCode ?: null];
        }
        $result = static function (string $outcome, ?string $error = null, ?string $messageId = null) use ($httpCode): array {
            return ['outcome' => $outcome, 'provider_message_id' => $messageId,
                'error' => $error, 'http_code' => $httpCode];
        };
        if ($httpCode === 429) {
            return $result('rate_limited', 'Rate limited by SMS API PH; will retry.');
        }
        $payload = json_decode((string) $response, true);
        if ($httpCode < 200 || $httpCode >= 300) {
            // Authentication and other client errors are rejected requests. A server
            // error may have happened after acceptance; do not blindly resend it.
            if ($httpCode >= 500 || $httpCode === 408) {
                return $result('unconfirmed', 'SMS API PH returned HTTP ' . $httpCode . '; acceptance unknown, automatic retry paused.');
            }
            $reason = match ($httpCode) {
                401, 403 => 'SMS API PH authentication or permission rejected; check the API key.',
                400, 422 => 'SMS API PH rejected the request parameters.',
                404 => 'SMS API PH endpoint not found; check configuration.',
                402 => 'SMS API PH requires payment or credits.',
                default => 'SMS API PH rejected the request.',
            };
            return $result('failed', $reason . ' (HTTP ' . $httpCode . ')');
        }
        if (! is_array($payload)) {
            return $result('unconfirmed', 'SMS API PH returned a non-JSON response; acceptance unknown, automatic retry paused.');
        }
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $messageId = null;
        foreach ([$data['id'] ?? null, $data['messageId'] ?? null, $data['message_id'] ?? null,
            $payload['id'] ?? null, $payload['messageId'] ?? null, $payload['message_id'] ?? null] as $candidate) {
            // Persist only a bounded opaque identifier, never arbitrary response text.
            if ((is_string($candidate) || is_int($candidate)) && preg_match('/^[A-Za-z0-9._:-]{1,64}$/D', (string) $candidate)) {
                $messageId = (string) $candidate;
                break;
            }
        }
        $statuses = [];
        foreach ([$payload['status'] ?? null, $data['status'] ?? null] as $status) {
            if (is_string($status)) $statuses[] = strtolower(trim($status));
        }
        $success = $payload['success'] ?? null;
        $nestedSuccess = $data['success'] ?? null;
        $explicitFailure = in_array($success, [false, 0, '0', 'false'], true)
            || in_array($nestedSuccess, [false, 0, '0', 'false'], true)
            || ! empty($payload['error']) || ! empty($data['error'])
            || (bool) array_intersect($statuses, ['failed', 'failure', 'error', 'rejected', 'undelivered', 'invalid']);
        if ($explicitFailure) {
            return $result('failed', 'SMS API PH reported failure (HTTP ' . $httpCode . ').', $messageId);
        }
        if ($success === true || $nestedSuccess === true || $messageId !== null || array_intersect($statuses, ['success', 'accepted', 'queued', 'sent', 'delivered'])) {
            return $result('sent', null, $messageId);
        }
        // A 2xx response without positive evidence is not a successful submission.
        return $result('unconfirmed', 'SMS API PH returned no recognizable acceptance indicator; automatic retry paused.');
    }

    public static function configurationError(\Config\Sms $config): ?string
    {
        if ($config->apiKey === '' || preg_match('/[\r\n]/', $config->apiKey)) return 'SMS API PH API key is missing or invalid; queued messages are preserved.';
        $url = parse_url($config->endpoint);
        if (! is_array($url) || ($url['scheme'] ?? '') !== 'https' || empty($url['host']) || isset($url['user']) || isset($url['pass'])) {
            return 'SMS endpoint must be a valid HTTPS URL.';
        }
        if (! function_exists('curl_init')) return 'PHP cURL extension is unavailable.';
        return null;
    }

    public static function normalizePhone(?string $raw): ?string
    {
        if ($raw === null) return null;
        $phone = preg_replace('/[\s.()\-]+/u', '', $raw);
        if (preg_match('/^09\d{9}$/', $phone)) return $phone;
        if (preg_match('/^9\d{9}$/', $phone)) return '0' . $phone;
        if (preg_match('/^\+?639\d{9}$/', $phone)) return '0' . substr(ltrim($phone, '+'), 2);
        return null;
    }

    public static function flushQuietly(): void
    {
        try {
            (new self())->flush(1);
        } catch (Throwable $exception) {
            log_message('error', 'SMS dispatch unavailable: {class}', ['class' => get_class($exception)]);
        }
    }
}
