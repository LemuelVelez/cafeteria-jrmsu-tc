<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class ShrinkMenuImageUrls extends Migration
{
    public function up(): void
    {
        $this->replaceDimensions('w=800&h=600', 'w=480&h=360');
    }

    public function down(): void
    {
        $this->replaceDimensions('w=480&h=360', 'w=800&h=600');
    }

    private function replaceDimensions(string $from, string $to): void
    {
        $this->db->table('products')
            ->groupStart()
                ->like('image', 'https://images.unsplash.com/', 'after')
                ->orLike('image', 'https://images.pexels.com/', 'after')
            ->groupEnd()
            ->like('image', $from)
            ->set('image', 'REPLACE(image, ' . $this->db->escape($from) . ', ' . $this->db->escape($to) . ')', false)
            ->update();
    }
}
