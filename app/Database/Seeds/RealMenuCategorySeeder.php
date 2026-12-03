<?php
namespace App\Database\Seeds;

use App\Services\RealMenuCatalog;
use CodeIgniter\Database\Seeder;

final class RealMenuCategorySeeder extends Seeder
{
    public function run(): void
    {
        $db = $this->db;
        $db->transBegin();
        try {
            $now = date('Y-m-d H:i:s');
            foreach (RealMenuCatalog::CATEGORIES as $slug=>[$name,$order]) {
                $data = ['name'=>$name,'sort_order'=>$order,'is_active'=>1,'deleted_at'=>null,'updated_at'=>$now];
                if ($db->table('categories')->where('slug',$slug)->countAllResults()) {
                    $db->table('categories')->where('slug',$slug)->update($data);
                } else {
                    $db->table('categories')->insert($data+['slug'=>$slug,'created_at'=>$now]);
                }
            }
            $db->table('categories')->whereNotIn('slug',array_keys(RealMenuCatalog::CATEGORIES))->update(['is_active'=>0]);
            if (!$db->transStatus()) throw new \RuntimeException('Real menu categories could not be saved.');
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }
}
