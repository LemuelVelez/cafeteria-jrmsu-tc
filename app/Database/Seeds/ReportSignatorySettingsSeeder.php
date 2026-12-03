<?php
namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

final class ReportSignatorySettingsSeeder extends Seeder
{
    public const DEFAULTS = [
        'report_prepared_by_name'=>'REBECCA ALBERCA',
        'report_checked_by_name'=>'MA. RACHEL L. OLIVAR',
        'on_call_prepared_by_name'=>'',
        'on_call_noted_by_name'=>'',
        'on_call_approved_by_name'=>'',
    ];

    public function run(): void
    {
        $table = $this->db->table('settings');
        $now = date('Y-m-d H:i:s');
        foreach (self::DEFAULTS as $key=>$value) {
            if ($table->where('setting_key',$key)->countAllResults()) continue;
            $table->insert(['setting_key'=>$key,'setting_value'=>$value,'setting_type'=>'string',
                'description'=>'Report signatory name.','created_at'=>$now,'updated_at'=>$now]);
        }
    }
}
