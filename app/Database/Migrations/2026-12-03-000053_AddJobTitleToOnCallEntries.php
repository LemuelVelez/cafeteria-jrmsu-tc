<?php
namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddJobTitleToOnCallEntries extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('on_call_work_entries', ['job_title'=>['type'=>'VARCHAR','constraint'=>100,'null'=>true,'after'=>'staff_name']]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('on_call_work_entries', 'job_title');
    }
}
