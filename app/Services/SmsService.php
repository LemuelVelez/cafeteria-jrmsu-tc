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
        $stats = ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'rate_limited' => 0, 'unconfirmed' => 0];
        // Preserve any existing queued rows while SMS is disabled.
        if (! config(\Config\Sms::class)->enabled) return $stats;
        $db = $this->db();
        // Do not send messages before the reporting migration is installed: a failed
        // attempt insert after sending would leave the outbox queued and risk duplicates.
        if (! $db->tableExists('sms_dispatch_attempts')) {
            throw new \RuntimeException('SMS reporting migration is required before dispatch.');
        }
        // Prevent overlapping HTTP senders, without holding a database transaction over the request.
        $lock = (int) $db->query("SELECT GET_LOCK('cafeteria.sms-dispatch',0) held")->getRow('held');
        if ($lock !== 1) return $stats;
        try {
            $rows = $db->table('sms_outbox')->where('status', 'queued')->where('attempts <', 3)
                ->orderBy('id', 'ASC')->limit(max(1, min(100, $limit)))->get()->getResultArray();
            $config = config(\Config\Sms::class);
            foreach ($rows as $index => $row) {
                $sendAttempted = false;
                $outcome = 'failed';
                $changes = [];
                $httpCode = null;
                $providerMessageId = null;
                $attemptedAt = date('Y-m-d H:i:s');
                try {
                    $user = $db->table('users')->select('phone')->where('id', (int) $row['user_id'])->get()->getRowArray();
                    $phone = self::normalizePhone(FieldEncryption::open($user['phone'] ?? null));
                    if ($phone === null) {
                        $outcome = 'skipped';
                        $changes['last_error'] = 'No valid PH mobile number';
                    } elseif ($config->apiKey === '') {
                        $outcome = 'skipped';
                        $changes['last_error'] = 'SMS API PH API key not configured';
                    } else {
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
                } catch (Throwable $exception) {
                    // Never store provider credentials, phone numbers, or response bodies in error logs.
                    $outcome = $sendAttempted ? 'unconfirmed' : 'failed';
                    $changes['last_error'] = $sendAttempted
                        ? 'No reliable API response (connection or timeout error); acceptance unknown. Automatic retry paused to avoid duplicate SMS.'
                        : 'Local SMS dispatch failed before contacting the provider.';
                    log_message('error', 'SMS dispatch failed for outbox row {id}', ['id' => (int) $row['id']]);
                }

                try {
                    $db->transBegin();
                    $locked = $db->query('SELECT id,status,attempts FROM sms_outbox WHERE id=? FOR UPDATE', [(int) $row['id']])->getRowArray();
                    if ($locked && $locked['status'] === 'queued') {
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
                    $stats['failed']++;
                    log_message('error', 'SMS outbox update failed for row {id}', ['id' => (int) $row['id']]);
                }

                if ($outcome === 'rate_limited') break;
                if ($sendAttempted && $index < count($rows) - 1 && is_cli()) sleep(10);
            }
        } finally {
            $db->query("SELECT RELEASE_LOCK('cafeteria.sms-dispatch')");
        }
        return $stats;
    }

    private function sendViaSmsApiPh(array $row, string $phone, \Config\Sms $config): array
    {
        $response = service('curlrequest')->post($config->endpoint, [
            'headers' => [
                'x-api-key' => $config->apiKey,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
            'json' => [
                'recipient' => '+63' . substr($phone, 1),
                'message' => $row['message'],
            ],
            'timeout' => $config->timeout,
            'http_errors' => false,
            'allow_redirects' => false,
        ]);
        $httpCode = $response->getStatusCode();
        $result = static function (string $outcome, ?string $error = null, ?string $messageId = null) use ($httpCode): array {
            return ['outcome' => $outcome, 'provider_message_id' => $messageId,
                'error' => $error, 'http_code' => $httpCode];
        };
        if ($httpCode === 429) {
            return $result('rate_limited', 'Rate limited by SMS API PH; will retry.');
        }
        $payload = json_decode((string) $response->getBody(), true);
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

    public static function normalizePhone(?string $raw): ?string
    {
        if ($raw === null) return null;
        $phone = preg_replace('/[\s.()\-]+/u', '', $raw);
        if (preg_match('/^09\d{9}$/', $phone)) return $phone;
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
