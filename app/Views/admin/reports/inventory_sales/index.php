<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<h1 class="h3 section-title fw-bold">Daily Inventory of Counter Items Display and Sales Report</h1>
<form class="d-flex flex-wrap gap-2 align-items-end mb-3" method="get" action="<?= esc(base_url('admin/reports/inventory-sales'),'attr') ?>">
    <label class="form-label mb-0">Date<input class="form-control" type="date" name="date" value="<?= esc($report['date'],'attr') ?>" required></label>
    <button class="btn btn-primary" type="submit">Apply</button>
    <a class="btn btn-outline-secondary" target="_blank" rel="noopener" href="<?= esc(base_url('admin/reports/inventory-sales/print').'?'.http_build_query(['date'=>$report['date']]),'attr') ?>">Print / Save as PDF</a>
    <a class="btn btn-outline-primary" href="<?= esc(base_url('admin/reports/inventory-sales/export').'?'.http_build_query(['date'=>$report['date']]),'attr') ?>">Export to Word (.docx)</a>
    <a class="btn btn-outline-secondary" href="<?= esc(base_url('admin/cash-count').'?'.http_build_query(['date'=>$report['date']]),'attr') ?>">Cash Count / Reconciliation</a>
    <a class="btn btn-outline-secondary" target="_blank" rel="noopener" href="<?= esc(base_url('admin/cash-count/print').'?'.http_build_query(['date'=>$report['date']]),'attr') ?>">Print Cash Count</a>
</form>
<div class="surface-card p-3 mb-3">
    <h2 class="h5">Cash count for <?= esc($report['day_label']) ?></h2>
    <div class="row g-3">
        <div class="col-sm-6"><small>Saved counted cash</small><div class="fw-bold"><?= esc($report['cash_count_total']===null?'Not yet recorded':format_price($report['cash_count_total'])) ?></div></div>
        <div class="col-sm-6"><small>Credit Payment (manual entries)</small><div class="fw-bold"><?= esc(format_price($report['credit_total'])) ?></div></div>
    </div>
    <p class="small text-secondary mb-0 mt-2">Cash counts are saved separately from inventory sales totals. The Credit Payment row uses the saved manual credit entries for this date.</p>
</div>
<div class="surface-card p-3"><p class="text-center fw-bold"><?= esc($report['day_label']) ?></p><?= view('admin/reports/inventory_sales/_table',['report'=>$report]) ?></div>
<?= $this->endSection() ?>
