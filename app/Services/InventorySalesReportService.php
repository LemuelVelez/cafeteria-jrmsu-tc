<?php
namespace App\Services;

use App\Models\SettingModel;

final class InventorySalesReportService
{
    public const HEADERS = ['Items','Beg. Inv','Additional','Total','Withdrawn','End. Inv','No. of Items Sold','Cost of item sold','Total Cost','Selling Price','Total Amount of Items sold','Net Profit','Remarks'];

    public function build(string $date): array
    {
        DailyInventoryService::validateDate($date);
        $daily = (new DailyInventoryService())->report($date);
        $categories = db_connect()->table('categories')->where('is_active',1)->where('deleted_at',null)
            ->orderBy('sort_order')->orderBy('name')->get()->getResultArray();
        $byCategory = [];
        foreach ($daily['groups'] as $group) {
            foreach ($group['rows'] as $row) $byCategory[$row['category_id']][] = $row;
        }
        $groups = [];
        $grand = ['sold'=>0,'total_cost'=>0.0,'amount'=>0.0,'profit'=>0.0];
        foreach ($categories as $category) {
            foreach ($byCategory[$category['id']]??[] as $row) {
                $groups[$category['name']][] = $row;
                foreach ($grand as $field=>$_) if ($row[$field]!==null) $grand[$field] += $row[$field];
            }
        }
        $settings = (new SettingModel())->getValues(['report_prepared_by_name','report_checked_by_name'],'');
        return ['date'=>$date,'day_label'=>date('l, F d, Y',strtotime($date)),
            'groups'=>$groups,'credit_total'=>$daily['credit_total'],'cash_count_total'=>$daily['cash_count_total'],'grand'=>$grand,
            'prepared_by'=>$settings['report_prepared_by_name'],'checked_by'=>$settings['report_checked_by_name']];
    }

    public static function money(mixed $value): string
    {
        return $value===null ? '' : number_format((float)$value,2);
    }

    public static function itemCells(array $row): array
    {
        return [$row['name'],$row['beginning'],$row['additional'],$row['total_stock'],$row['withdrawn'],$row['ending'],$row['sold'],
            self::money($row['unit_cost']),self::money($row['total_cost']),self::money($row['price']),self::money($row['amount']),self::money($row['profit']),$row['remarks']];
    }

    public static function groupCells(string $name): array
    {
        return array_pad([$name],13,'');
    }

    public static function creditCells(array $report): array
    {
        $cells = self::groupCells('Credit Payment');
        $cells[10] = self::money($report['credit_total']);
        return $cells;
    }

    public static function grandCells(array $report): array
    {
        $cells = self::groupCells('GRAND TOTAL');
        $grand = $report['grand'];
        $cells[6] = $grand['sold'];
        $cells[8] = self::money($grand['total_cost']);
        $cells[10] = self::money($grand['amount']);
        $cells[11] = self::money($grand['profit']);
        return $cells;
    }
}
