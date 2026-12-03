<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\SettingModel;
use App\Services\SmsService;
use App\Services\AuditLogService;

class SmsReportController extends BaseController
{
    public function index()
    {
        $db = db_connect();
        $config = config(\Config\Sms::class);
        $query = $this->request->getGet();
        $mode = ($query['view'] ?? '') === 'messages' ? 'messages' : 'attempts';
        $labels = $mode === 'messages'
            ? ['sent' => 'API accepted / historical sent', 'failed' => 'Failed (retries exhausted)', 'queued' => 'Queued / retry pending', 'skipped' => 'Skipped', 'unconfirmed' => 'Acceptance unconfirmed']
            : ['sent' => 'API accepted', 'failed' => 'Failed attempt', 'rate_limited' => 'Rate limited', 'skipped' => 'Skipped', 'unconfirmed' => 'Acceptance unconfirmed'];
        $status = is_string($query['status'] ?? null) && isset($labels[$query['status']]) ? $query['status'] : '';
        $from = $this->date($query['from'] ?? null);
        $to = $this->date($query['to'] ?? null);
        if ($from !== '' && $to !== '' && $from > $to) {
            return redirect()->to('/admin/sms-reports')->with('error', 'Invalid date range.');
        }
        $filters = ['view' => $mode, 'status' => $status, 'from' => $from, 'to' => $to];
        $settingsEnabled = (string) (new SettingModel())->getValue('sms_order_notifications', '0') === '1';
        $data = ['title' => 'SMS Reports', 'filters' => $filters, 'labels' => $labels,
            'smsEnabled' => $config->enabled, 'keyConfigured' => $config->apiKey !== '',
            'settingsEnabled' => $settingsEnabled, 'configurationError' => SmsService::configurationError($config), 'schemaReady' => $db->tableExists('sms_dispatch_attempts')];
        if (! $data['schemaReady']) return $this->render('admin/sms_reports/index', $data);

        // Date ranges apply to dispatch time for attempts and creation time for messages.
        $builder = $mode === 'messages'
            ? $db->table('sms_outbox s')
            : $db->table('sms_dispatch_attempts a')->join('sms_outbox s', 's.id=a.sms_outbox_id');
        $dateColumn = $mode === 'messages' ? 's.created_at' : 'a.attempted_at';
        $statusColumn = $mode === 'messages' ? 's.status' : 'a.outcome';
        if ($from !== '') $builder->where($dateColumn . ' >=', $from . ' 00:00:00');
        if ($to !== '') $builder->where($dateColumn . ' <=', $to . ' 23:59:59');
        $counts = array_fill_keys(array_keys($labels), 0);
        foreach ((clone $builder)->select($statusColumn . ' AS outcome, COUNT(*) AS total')->groupBy($statusColumn)->get()->getResultArray() as $row) {
            if (isset($counts[$row['outcome']])) $counts[$row['outcome']] = (int) $row['total'];
        }
        if ($status !== '') $builder->where($statusColumn, $status);
        $total = (clone $builder)->countAllResults();
        $perPage = 30;
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($pages, is_scalar($query['page'] ?? null) ? (int) $query['page'] : 1));
        if ($mode === 'messages') {
            $builder->select('s.id, s.order_id, s.user_id, s.event, s.created_at AS recorded_at, s.status AS outcome, s.attempts, s.provider_message_id, s.last_error AS error_reason, s.sent_at');
        } else {
            $builder->select('a.id, s.id AS message_id, s.order_id, s.user_id, s.event, a.attempted_at AS recorded_at, a.outcome, a.api_attempted, a.http_status, a.provider_message_id, a.error_reason, s.status AS current_status');
        }
        $builder->orderBy($mode === 'messages' ? 's.id' : 'a.id', 'DESC');
        if (($query['format'] ?? '') === 'csv') {
            $handle = fopen('php://temp', 'w+');
            fwrite($handle, "\xEF\xBB\xBF");
            $headers = $mode === 'messages'
                ? ['ID','Order ID','User ID','Event','Created','Status','Attempts (excludes rate limits and skips)','Provider message ID','Last error','Accepted / legacy sent at']
                : ['Attempt ID','SMS ID','Order ID','User ID','Event','Attempted at','Outcome','API attempted','HTTP status','Provider message ID','Reason','Current message status'];
            fputcsv($handle, $headers, ',', '"', '');
            $result = $builder->get();
            while ($row = $result->getUnbufferedRow('array')) {
                fputcsv($handle, array_map([ReportController::class, 'safeCsvCell'], array_values($row)), ',', '"', '');
            }
            $result->freeResult();
            rewind($handle);
            $csv = stream_get_contents($handle);
            fclose($handle);
            return $this->response->setHeader('Content-Type', 'text/csv; charset=UTF-8')
                ->setHeader('Content-Disposition', 'attachment; filename="sms-' . $mode . '.csv"')->setBody($csv ?: '');
        }
        $lastApi = $db->table('sms_dispatch_attempts')->select('attempted_at, outcome, http_status, error_reason')
            ->where('api_attempted', 1)->orderBy('id', 'DESC')->limit(1)->get()->getRowArray();
        $lastAccepted = $db->table('sms_dispatch_attempts')->select('attempted_at')->where('outcome', 'sent')
            ->orderBy('id', 'DESC')->limit(1)->get()->getRowArray();
        return $this->render('admin/sms_reports/index', $data + [
            'pendingCount' => $db->table('sms_outbox')->where('status', 'queued')->where('attempts <', 3)->countAllResults(),
            'counts' => $counts, 'rows' => $builder->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray(),
            'total' => $total, 'page' => $page, 'pages' => $pages, 'lastApi' => $lastApi, 'lastAccepted' => $lastAccepted,
        ]);
    }

    public function dispatch()
    {
        $redirect = redirect()->to('/admin/sms-reports?view=attempts');
        try {
            (new AuditLogService())->record('sms_queue_dispatch_requested');
            $stats = (new SmsService())->flush(1);
            if ($stats['blocked_reason'] !== null) return $redirect->with('error', $stats['blocked_reason']);
            if ($stats['sent'] > 0) return $redirect->with('success', 'SMS API accepted one queued message. Handset delivery is not confirmed.');
            if ($stats['failed'] || $stats['unconfirmed'] || $stats['rate_limited']) {
                return $redirect->with('error', 'SMS was not confirmed as accepted. See the latest dispatch attempt for the reason.');
            }
            if ($stats['skipped']) return $redirect->with('success', 'One ineligible or stale message was skipped. No SMS sent.');
            return $redirect->with('success', 'No eligible queued SMS is due. Check the message history or wait for retry cooldown.');
        } catch (\Throwable $e) {
            log_message('error', 'Admin SMS dispatch unavailable: {class}', ['class' => get_class($e)]);
            return $redirect->with('error', 'SMS dispatch unavailable. Check migration, database access and server configuration.');
        }
    }

    private function date(mixed $value): string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) return '';
        [$year, $month, $day] = array_map('intval', explode('-', $value));
        return checkdate($month, $day, $year) ? $value : '';
    }
}
