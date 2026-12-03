<?php
namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class ClearProductBundlePricing extends Migration
{
    public function up(): void
    {
        $this->db->table('products')->update(['bundle_quantity'=>null,'bundle_price'=>null]);
    }

    public function down(): void
    {
        // Previous bundle prices cannot be reconstructed.
    }
}
