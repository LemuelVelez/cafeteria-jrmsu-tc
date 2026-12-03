<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>Daily Inventory and Sales Report</title>
<style>
@page { size: legal landscape; margin: 10mm; }
body{font:12px Arial,sans-serif;color:#000;margin:10mm}h1{font-size:16px;text-align:center;margin:12px 0}.date{text-align:center;margin:10px 0}.date span{display:inline-block;border-bottom:1px solid #000;min-width:200px}.inventory-sales-table{font-size:10px;border-collapse:collapse;width:100%;table-layout:fixed}.inventory-sales-table th,.inventory-sales-table td{border:1px solid #000;padding:3px 2px;overflow-wrap:anywhere;text-align:center;vertical-align:middle}.inventory-sales-table th:first-child,.inventory-sales-table td:first-child{width:14%;text-align:left}.inventory-sales-table th:last-child,.inventory-sales-table td:last-child{width:10%;text-align:left}.inventory-sales-table th{text-align:center!important}.fw-bold{font-weight:bold}thead{display:table-header-group}tr{break-inside:avoid}.signature-row{display:flex;justify-content:space-between;width:85%;margin:22px auto 0;break-inside:avoid}.signature-row>div{width:40%}.signature-row strong{display:block;margin:14px 0 0 16px;text-transform:uppercase}@media print{body{margin:0}.d-print-none{display:none!important}}
</style></head><body>
<button class="d-print-none" onclick="window.print()">Print</button>
<?= view('reports/_letterhead') ?>
<h1>DAILY INVENTORY OF COUNTER ITEMS DISPLAY AND SALES REPORT</h1>
<div class="date"><span><?= esc($report['day_label']) ?></span><div><small>Day/Date</small></div></div>
<?= view('admin/reports/inventory_sales/_table',['report'=>$report]) ?>
<div class="signature-row"><div>Prepared by:<strong><?= esc(mb_strtoupper($report['prepared_by'])) ?></strong></div><div>Checked by:<strong><?= esc(mb_strtoupper($report['checked_by'])) ?></strong></div></div>
</body></html>
