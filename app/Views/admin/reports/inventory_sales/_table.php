<?php use App\Services\InventorySalesReportService as Report; ?>
<div class="table-responsive"><table class="table table-bordered table-sm inventory-sales-table">
<thead><tr><?php foreach(Report::HEADERS as $header): ?><th scope="col" class="text-center fw-bold"><?= esc($header) ?></th><?php endforeach; ?></tr></thead>
<tbody>
<?php foreach($report['groups'] as $category=>$rows): ?>
<tr class="fw-bold group-row"><?php foreach(Report::groupCells($category) as $cell): ?><td><?= esc($cell) ?></td><?php endforeach; ?></tr>
<?php foreach($rows as $row): ?><tr><?php foreach(Report::itemCells($row) as $cell): ?><td><?= esc((string)$cell) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
<?php endforeach; ?>
<tr><?php foreach(Report::creditCells($report) as $cell): ?><td><?= esc($cell) ?></td><?php endforeach; ?></tr>
<tr class="fw-bold"><?php foreach(Report::grandCells($report) as $cell): ?><td><?= esc((string)$cell) ?></td><?php endforeach; ?></tr>
</tbody></table></div>
