<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Cash Denomination <?= esc($date) ?></title>
    <link rel="stylesheet" href="<?= esc(base_url('assets/css/cash-count-print.css'),'attr') ?>">
    <script src="<?= esc(base_url('assets/js/cash-count.js'),'attr') ?>" defer></script>
</head>
<body>
    <button type="button" class="d-print-none" data-cash-print>Print / Save as PDF</button>
    <?= view('reports/_letterhead') ?>
    <h1>SALES / CASH DENOMINATION</h1>
    <div class="report-date"><span><?= esc(date('l, F d, Y',strtotime($date))) ?></span><small>Day/Date</small></div>
    <table class="denominations">
        <thead><tr><th>Denomination</th><th>Pieces</th><th>Subtotal</th></tr></thead>
        <tbody>
        <?php foreach($count['lines'] as $denom=>$line): ?>
            <tr><td><?= esc(format_price((float)$denom)) ?></td><td><?= esc($line['pieces']) ?></td><td><?= esc(format_price($line['subtotal'])) ?></td></tr>
        <?php endforeach; ?>
        <tr><th colspan="2">Grand Total Cash Sales</th><th><?= esc(format_price($count['total'])) ?></th></tr>
        </tbody>
    </table>
    <h2>Credit Sales (manual)</h2>
    <table class="credits">
        <thead><tr><th>Customer / office</th><th>Amount</th><th>Remarks</th></tr></thead>
        <tbody>
        <?php foreach($credits as $entry): ?>
            <tr><td><?= esc($entry['name']) ?></td><td><?= esc(format_price($entry['amount'])) ?></td><td><?= esc($entry['remarks']) ?></td></tr>
        <?php endforeach; ?>
        <tr><th>Total credit</th><th><?= esc(format_price($row['credit_total']??0)) ?></th><td></td></tr>
        </tbody>
    </table>
    <table class="reconciliation">
        <tbody>
        <tr><th>Expected paid cash</th><td><?= esc(format_price($expected)) ?></td></tr>
        <tr><th>Counted cash</th><td><?= esc(format_price($count['total'])) ?></td></tr>
        <tr><th><?= esc($variance>=0?'Over':'Short') ?></th><td><?= esc(format_price(abs($variance))) ?></td></tr>
        </tbody>
    </table>
    <?php if (!$row): ?><p class="record-status">No cash count has been saved for this date.</p><?php endif; ?>
    <div class="signatures">
        <div>Prepared by:<div class="signature-name"><?= esc(mb_strtoupper((string)$signatories['report_prepared_by_name'])) ?></div></div>
        <div>Checked by:<div class="signature-name"><?= esc(mb_strtoupper((string)$signatories['report_checked_by_name'])) ?></div></div>
    </div>
    <div class="record-status">
        <div>Recorded preparation: <?= esc($row['prepared_name']??'Pending') ?> · <?= esc($row['created_at']??'—') ?></div>
        <div>Recorded approval: <?= esc($row['checked_name']??'Pending') ?> · <?= esc($row['checked_at']??'—') ?></div>
    </div>
</body>
</html>
