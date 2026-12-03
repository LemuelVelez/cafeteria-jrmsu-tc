<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>On-call wage</title>
<style>
@page { size: A4 portrait; margin: 12mm; }
body{font:12px Arial,sans-serif;color:#000;margin:12mm}h1{font-size:18px;margin:12px 0} .center{text-align:center} .period{display:inline-block;border-bottom:1px solid #000;padding:0 12px;margin-top:12px}table{border-collapse:collapse;width:100%;table-layout:fixed;margin-top:14px}th,td{border:1px solid #000;padding:5px 3px;overflow-wrap:anywhere}th{text-align:center}td{text-align:center;height:24px}td:first-child,td:nth-child(2){text-align:left}thead{display:table-header-group}tr{break-inside:avoid}.signatures{margin-top:30px;break-inside:avoid}.signature{flex:1}.line{display:table;min-width:160px;text-align:center;border-bottom:1px solid #000;min-height:16px;padding:0 5px;margin:18px 0 0 16px}.role{margin-left:16px;width:170px;text-align:center}.pair{display:flex;gap:24px;margin-top:24px}@media print{body{margin:0}.d-print-none{display:none!important}}
</style></head><body>
<button class="d-print-none" onclick="window.print()">Print</button>
<?= view('reports/_letterhead') ?>
<div class="center"><h1>ON-CALL WAGE</h1><div>JRMSU-TC Cafeteria On-call Service Crew Payroll</div><div class="period"><?= esc($period) ?></div><div><small>Period Covered</small></div></div>
<table><colgroup><col style="width:18%"><col style="width:14%"><col style="width:10%"><col style="width:12%"><col style="width:12%"><col style="width:12%"><col style="width:11%"><col style="width:11%"></colgroup><thead><tr><?php foreach(['Names','Job Title','Rate/Hour','No. of Hours Rendered','Extra Minute Rendered','Total Amount','Date Paid','Signature'] as $heading): ?><th><?= esc($heading) ?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach($grouped as $r): ?><tr><td><?= esc($r['staff_name']) ?></td><td><?= esc($r['job_title']) ?></td><td><?= esc(number_format((float)$r['hourly_rate'],2)) ?></td><td><?= esc($r['hours']) ?></td><td><?= esc($r['minutes']) ?></td><td><?= esc(number_format($r['amount'],2)) ?></td><td></td><td></td></tr><?php endforeach; ?>
<?php if (!$grouped): for($i=0;$i<3;$i++): ?><tr><?php for($j=0;$j<8;$j++): ?><td></td><?php endfor; ?></tr><?php endfor; endif; ?>
<tr><td><strong>TOTAL</strong></td><td></td><td></td><td></td><td></td><td><strong><?= esc(number_format($total,2)) ?></strong></td><td></td><td></td></tr></tbody></table>
<div class="signatures"><div class="signature">Prepared By:<div class="line"><?= esc($signatories['on_call_prepared_by_name']) ?></div><div class="role">IGP Cafeteria-Clerk</div></div><div class="pair"><div class="signature">Noted By:<div class="line"><?= esc($signatories['on_call_noted_by_name']) ?></div><div class="role">Food Service Supervisor</div></div><div class="signature">Approved:<div class="line"><?= esc($signatories['on_call_approved_by_name']) ?></div><div class="role">IGP Unit Head</div></div></div></div>
</body></html>
