<?php
namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class DeactivateAllPromotions extends Migration
{
    public function up(): void
    {
        $this->db->table('promos')->update(['is_active'=>0]);
    }

    public function down(): void
    {
        // Deliberately do not reactivate historical promotions.
    }
}
