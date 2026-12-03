<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="surface-card p-3 mb-3"><?= view('reports/_letterhead') ?></div>
<h1 class="h3">SALES / Cash Denomination</h1><p>Asia/Manila business date. Expected cash uses the paid orders' creation date, exactly as the Sales report does. Manually recorded credits are not POS payments.</p>
<form class="d-flex gap-2 mb-3" method="get"><label>Date <input class="form-control" type="date" name="date" value="<?= esc($date,'attr') ?>" <?= !$isAdmin?'max="'.date('Y-m-d').'" min="'.date('Y-m-d').'"':'' ?>></label><button class="btn btn-outline-primary align-self-end">View</button><a class="btn btn-outline-secondary align-self-end" target="_blank" rel="noopener" href="<?= base_url(($isAdmin?'admin':'cashier').'/cash-count/print').'?date='.urlencode($date) ?>">Print</a><?php if($isAdmin): ?><a class="btn btn-outline-secondary align-self-end" href="<?= esc(base_url('admin/reports/inventory-sales').'?'.http_build_query(['date'=>$date]),'attr') ?>">Inventory &amp; Sales Report</a><?php endif; ?></form>
<?php if($row && $row['checked_at']): ?><div class="alert alert-info">Checked and locked on <?= esc($row['checked_at']) ?> by <?= esc($row['checked_name']??'Admin') ?>.</div><?php endif; ?>
<div class="row g-3 mb-3">
<?php foreach([['Expected paid cash',$expected,'expected'],['Counted cash',$count['total'],'counted'],[($variance>=0?'Over':'Short'),abs($variance),'variance'],['Manually recorded credit sales',(float)($row['credit_total']??0),'credits']] as [$label,$value,$key]): ?><div class="col-md-3"><div class="surface-card p-3"><small data-cash-label="<?= esc($key,'attr') ?>"><?= esc($label) ?></small><h3 data-cash-summary="<?= esc($key,'attr') ?>"><?= esc(format_price($value)) ?></h3></div></div><?php endforeach; ?>
</div>
<form action="<?= base_url(($isAdmin?'admin':'cashier').'/cash-count') ?>" method="post" class="surface-card p-4" data-cash-count data-expected="<?= esc((string)$expected,'attr') ?>"><?= csrf_field() ?><input type="hidden" name="date" value="<?= esc($date,'attr') ?>">
<h2 class="h5">Cash denomination count</h2><table class="table table-sm"><thead><tr><th>Denomination</th><th>Pieces</th><th>Line subtotal</th></tr></thead><tbody>
<?php foreach(\App\Services\CashCountPolicy::DENOMINATIONS as $denom): $line=$count['lines'][(string)$denom]; ?><tr><td>₱<?= number_format($denom) ?></td><td><input class="form-control" style="max-width:180px" type="number" min="0" max="1000000" step="1" data-denomination="<?= esc((string)$denom,'attr') ?>" name="pieces[<?= $denom ?>]" value="<?= (int)$line['pieces'] ?>" <?= !empty($row['checked_at'])?'disabled':'' ?>></td><td data-cash-subtotal><?= esc(format_price($line['subtotal'])) ?></td></tr><?php endforeach; ?>
<tr class="fw-bold"><td colspan="2">Grand Total Cash Sales</td><td data-cash-total><?= esc(format_price($count['total'])) ?></td></tr></tbody></table>
<h2 class="h5 mt-4">Credit Sales (not paid through POS)</h2>
<p class="small text-secondary">Enter a customer or office and amount; leave unused rows empty.</p>
<?php for($i=0;$i<max(3,count($credits)+1);$i++): $credit=$credits[$i]??[]; ?><div class="row g-2 mb-2"><div class="col-md-5"><input class="form-control" name="credit_name[]" placeholder="Customer / office" maxlength="150" value="<?= esc($credit['name']??'','attr') ?>" <?= !empty($row['checked_at'])?'disabled':'' ?>></div><div class="col-md-2"><input type="number" step="0.01" min="0" class="form-control" name="credit_amount[]" placeholder="₱ Amount" value="<?= esc($credit['amount']??'','attr') ?>" <?= !empty($row['checked_at'])?'disabled':'' ?>></div><div class="col-md-5"><input class="form-control" name="credit_remarks[]" maxlength="1000" placeholder="Remarks" value="<?= esc($credit['remarks']??'','attr') ?>" <?= !empty($row['checked_at'])?'disabled':'' ?>></div></div><?php endfor; ?>
<p class="small text-secondary mb-2">Totals update as you type. Save the count to record changes and update the Inventory &amp; Sales Report.</p>
<?php if(empty($row['checked_at'])): ?><button class="btn btn-primary">Save count</button><?php endif; ?>
</form>
<div class="surface-card p-3 mt-3">
<h2 class="h5">Report signatories</h2>
<div class="row g-3 mb-3">
    <div class="col-sm-6">Prepared by:<div class="fw-bold text-uppercase border-bottom mt-2 pb-1"><?= esc(mb_strtoupper((string)$signatories['report_prepared_by_name'])) ?>&nbsp;</div></div>
    <div class="col-sm-6">Checked by:<div class="fw-bold text-uppercase border-bottom mt-2 pb-1"><?= esc(mb_strtoupper((string)$signatories['report_checked_by_name'])) ?>&nbsp;</div></div>
</div>
<h2 class="h6">Recorded approval status</h2><p>Prepared by: <?= esc($row['prepared_name']??'Pending') ?> · <?= esc($row['created_at']??'—') ?></p><p>Checked by: <?= esc($row['checked_name']??'Pending') ?> · <?= esc($row['checked_at']??'—') ?></p>
<?php if($isAdmin && $row && !$row['checked_at']): ?><form method="post" action="<?= base_url('admin/cash-count/approve') ?>"><?= csrf_field() ?><input type="hidden" name="date" value="<?= esc($date,'attr') ?>"><button class="btn btn-success">Check and lock</button></form><?php endif; ?>
<?php if($isAdmin && $row && $row['checked_at']): ?><form method="post" action="<?= base_url('admin/cash-count/reopen') ?>"><?= csrf_field() ?><input type="hidden" name="date" value="<?= esc($date,'attr') ?>"><label>Required reason for reopening<input class="form-control mb-2" name="reason" maxlength="1000" required></label><button class="btn btn-outline-danger">Reopen count (audited)</button></form><?php endif; ?></div>
<h2 class="h5 mt-4">Expected cash by cashier (paid orders)</h2><table class="table"><thead><tr><th>Cashier</th><th>Orders</th><th>Expected</th></tr></thead><tbody><?php foreach($byCashier as $cashier): ?><tr><td><?= esc($cashier['cashier']) ?></td><td><?= (int)$cashier['orders'] ?></td><td><?= esc(format_price($cashier['total'])) ?></td></tr><?php endforeach; ?></tbody></table>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= esc(base_url('assets/js/cash-count.js'),'attr') ?>" defer></script>
<?= $this->endSection() ?>
