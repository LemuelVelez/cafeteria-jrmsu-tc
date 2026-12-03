<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<?php
$url = base_url('admin/sms-reports');
$mode = $filters['view'];
$colors = ['sent' => 'success', 'failed' => 'danger', 'queued' => 'warning', 'rate_limited' => 'warning', 'skipped' => 'secondary', 'unconfirmed' => 'warning'];
$link = static fn(array $changes): string => esc($url . '?' . http_build_query(array_replace($filters, $changes)), 'attr');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div><h1 class="h3 section-title fw-bold mb-1">SMS Reports</h1><p class="text-secondary mb-0">SMS API PH submission history and dispatch diagnostics.</p></div>
    <div class="d-flex gap-2"><a class="btn btn-outline-secondary" href="<?= esc(base_url('admin/settings'), 'attr') ?>">SMS settings</a><a class="btn btn-outline-primary" href="<?= $link([]) ?>">Refresh</a></div>
</div>
<div class="surface-card p-3 mb-3">
    <h2 class="h5">Provider configuration</h2>
    <div class="row g-3">
        <div class="col-sm-4">SMS service <span class="badge text-bg-<?= $smsEnabled ? 'success' : 'secondary' ?>"><?= $smsEnabled ? 'Enabled' : 'Disabled' ?></span></div>
        <div class="col-sm-4">API key <span class="badge text-bg-<?= $keyConfigured ? 'success' : 'danger' ?>"><?= $keyConfigured ? 'Configured' : 'Missing' ?></span></div>
        <div class="col-sm-4">New order SMS <span class="badge text-bg-<?= $settingsEnabled ? 'success' : 'secondary' ?>"><?= $settingsEnabled ? 'Enabled' : 'Disabled' ?></span></div>
    </div>
    <?php if ($configurationError !== null): ?><p class="text-danger mt-2 mb-0"><?= esc($configurationError) ?></p><?php endif; ?>
    <p class="small text-secondary mt-2 mb-0">Configuration alone does not prove connectivity. This report records actual send attempts, not a live provider health check. Disabling new order SMS stops new queue entries; disabling the SMS service stops dispatch.</p>
</div>
<?php if (!$schemaReady): ?>
<div class="alert alert-warning">SMS attempt reporting requires the latest database migration. Run <code>php spark migrate --all</code> before using the report.</div>
<?php else: ?>
<div class="surface-card p-3 mb-3">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
        <h2 class="h5 mb-0">Latest recorded API activity (all dates)</h2>
        <form method="post" action="<?= esc(base_url('admin/sms-reports/dispatch'), 'attr') ?>">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-primary" <?= (!$smsEnabled || $configurationError !== null || $pendingCount === 0) ? 'disabled' : '' ?>>Dispatch next queued SMS</button>
        </form>
    </div>
    <p class="small text-secondary mb-2"><?= esc($pendingCount) ?> queued message(s). Automatic dispatch requires <code>php spark notifications:sms</code> scheduled every minute. The button processes one eligible message; rate limits and retry cooldowns still apply.</p>
    <?php if ($lastApi): ?>
        <div class="d-flex flex-wrap gap-3 align-items-center">
            <span class="badge text-bg-<?= esc($colors[$lastApi['outcome']] ?? 'secondary', 'attr') ?>"><?= esc(['sent'=>'API accepted','failed'=>'Failed','rate_limited'=>'Rate limited','unconfirmed'=>'Acceptance unconfirmed'][$lastApi['outcome']] ?? $lastApi['outcome']) ?></span>
            <span><?= esc($lastApi['attempted_at']) ?></span><span>HTTP <?= esc($lastApi['http_status'] ?? 'No response') ?></span>
            <?php if ($lastApi['error_reason']): ?><span><?= esc($lastApi['error_reason']) ?></span><?php endif; ?>
        </div>
    <?php else: ?><p class="mb-1">No API attempts recorded since reporting was installed.</p><?php endif; ?>
    <p class="small mb-0 mt-2">Last recorded API acceptance: <strong><?= esc($lastAccepted['attempted_at'] ?? 'None recorded') ?></strong></p>
</div>
<div class="alert alert-info small">API accepted means the gateway acknowledged the submission, not that the recipient's phone received it. Delivery receipts are not available in the current integration. Unconfirmed responses are not automatically retried to avoid duplicate messages. Queued failures may be retried up to three counted attempts, with a one-minute backoff. Rate limits remain queued. Historical failed messages are not automatically resent because their original acceptance is unknown. Outdated order notifications are skipped.</div>
<div class="d-flex gap-2 mb-3">
    <a class="btn <?= $mode === 'attempts' ? 'btn-primary' : 'btn-outline-primary' ?>" href="<?= $link(['view'=>'attempts','status'=>'']) ?>">Dispatch attempts</a>
    <a class="btn <?= $mode === 'messages' ? 'btn-primary' : 'btn-outline-primary' ?>" href="<?= $link(['view'=>'messages','status'=>'']) ?>">Message history / queue</a>
</div>
<form class="surface-card p-3 mb-3" method="get" action="<?= esc($url, 'attr') ?>">
    <input type="hidden" name="view" value="<?= esc($mode, 'attr') ?>">
    <div class="row g-2 align-items-end">
        <div class="col-sm-3"><label for="sms-from" class="form-label">From</label><input id="sms-from" class="form-control" type="date" name="from" value="<?= esc($filters['from'], 'attr') ?>"></div>
        <div class="col-sm-3"><label for="sms-to" class="form-label">To</label><input id="sms-to" class="form-control" type="date" name="to" value="<?= esc($filters['to'], 'attr') ?>"></div>
        <div class="col-sm-3"><label for="sms-status" class="form-label">Status</label><select id="sms-status" class="form-select" name="status"><option value="">All statuses</option><?php foreach ($labels as $key=>$label): ?><option value="<?= esc($key, 'attr') ?>" <?= $filters['status'] === $key ? 'selected' : '' ?>><?= esc($label) ?></option><?php endforeach; ?></select></div>
        <div class="col-sm-3 d-flex flex-wrap gap-2"><button class="btn btn-primary" type="submit">Filter</button><a class="btn btn-outline-secondary" href="<?= $link(['format'=>'csv']) ?>">Export CSV</a></div>
    </div>
    <div class="form-text">Dates refer to <?= $mode === 'attempts' ? 'attempt time' : 'message creation time' ?>. Leave blank for all dates.</div>
</form>
<div class="row g-2 mb-3">
    <?php foreach ($counts as $key=>$count): ?>
    <div class="col-6 col-md"><a class="surface-card d-block h-100 p-3 text-decoration-none" href="<?= $link(['status'=>$key]) ?>"><div class="small text-secondary"><?= esc($labels[$key]) ?></div><div class="h3 mb-0 text-<?= esc($colors[$key], 'attr') ?>"><?= esc(number_format($count)) ?></div></a></div>
    <?php endforeach; ?>
</div>
<?php if ($mode === 'messages'): ?>
<p class="small text-secondary">Includes pre-existing outbox records. Historical sent entries were recorded by the older sender and may lack reliable acceptance evidence or attempt details. Attempts shown exclude rate limits and skips. Older generic failure reasons were recorded before detailed logging and cannot be reconstructed. Select Dispatch attempts for newly recorded HTTP and transport diagnostics.</p>
<?php else: ?>
<p class="small text-secondary">Every recorded dispatch result is included, even failures before a later successful retry. Phone numbers, message content, raw API responses and credentials are not displayed or exported.</p>
<?php endif; ?>
<div class="surface-card table-card"><div class="table-responsive"><table class="table align-middle mb-0">
<thead><tr><th><?= $mode === 'attempts' ? 'Attempted at' : 'Created at' ?></th><th>SMS ID / Order / User</th><th>Event</th><th>Status</th><?php if ($mode === 'attempts'): ?><th>HTTP / API</th><th>Current message status</th><?php else: ?><th>Attempts</th><th>Accepted / legacy sent at</th><?php endif; ?><th>Provider message ID</th><th style="min-width: 15rem">Reason</th></tr></thead>
<tbody>
<?php foreach ($rows as $row): ?>
<tr><td class="text-nowrap"><?= esc($row['recorded_at']) ?></td><td class="text-nowrap">SMS #<?= esc($row['message_id'] ?? $row['id']) ?><br><small>Order <?= esc($row['order_id'] ?? '—') ?> · User <?= esc($row['user_id']) ?></small></td><td><?= esc($row['event']) ?></td>
<td><span class="badge text-bg-<?= esc($colors[$row['outcome']] ?? 'secondary', 'attr') ?>"><?= esc($labels[$row['outcome']] ?? $row['outcome']) ?></span></td>
<?php if ($mode === 'attempts'): ?><td><?= esc($row['http_status'] ?? ((int)$row['api_attempted'] === 1 ? 'No response' : 'Not contacted')) ?></td><td><?= esc($row['current_status']) ?></td><?php else: ?><td><?= esc($row['attempts']) ?></td><td><?= esc($row['sent_at'] ?? '—') ?></td><?php endif; ?>
<td class="text-break"><?= esc($row['provider_message_id'] ?? '—') ?></td><td><?= esc($row['error_reason'] ?? '—') ?></td></tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="8" class="text-center text-secondary py-4">No records match the selected filters.</td></tr><?php endif; ?>
</tbody></table></div></div>
<nav class="d-flex align-items-center justify-content-between mt-3" aria-label="SMS report pages">
    <span class="small"><?= esc(number_format($total)) ?> records · Page <?= esc($page) ?> of <?= esc($pages) ?></span>
    <div class="d-flex gap-2"><?php if ($page > 1): ?><a class="btn btn-sm btn-outline-secondary" href="<?= $link(['page'=>$page-1]) ?>">Previous</a><?php endif; ?><?php if ($page < $pages): ?><a class="btn btn-sm btn-outline-secondary" href="<?= $link(['page'=>$page+1]) ?>">Next</a><?php endif; ?></div>
</nav>
<?php endif; ?>
<?= $this->endSection() ?>
