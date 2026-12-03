<?php
namespace App\Database\Seeds;

use App\Services\InventoryService;
use App\Services\RealMenuCatalog;
use CodeIgniter\Database\Seeder;

final class RealMenuProductSeeder extends Seeder
{
    public function run(): void
    {
        $db = $this->db;
        $inventory = new InventoryService($db);
        $categories = array_column($db->table('categories')->whereIn('slug',array_keys(RealMenuCatalog::CATEGORIES))->get()->getResultArray(),'id','slug');
        foreach (RealMenuCatalog::all() as $item) {
            $db->transBegin();
            try {
                if (!isset($categories[$item['category_slug']])) throw new \RuntimeException('Run RealMenuCategorySeeder first.');
                $now = date('Y-m-d H:i:s');
                $existing = $db->query('SELECT * FROM products WHERE slug=? FOR UPDATE',[$item['slug']])->getRowArray();
                $data = ['name'=>$item['name'],'category_id'=>$categories[$item['category_slug']],
                    'price'=>$item['price']??0,'stock_unit'=>$item['stock_unit'],'is_available'=>$item['price']!==null?1:0,
                    'bundle_quantity'=>null,'bundle_price'=>null,'deleted_at'=>null,
                    'description'=>$item['price']===null?'Price to be confirmed by the cafeteria.':'','updated_at'=>$now];
                if (!$existing) {
                    $db->table('products')->insert($data+['slug'=>$item['slug'],'stock'=>0,'max_stock'=>50,'reorder_level'=>5,
                        'standard_unit_cost'=>null,'nutrition_source'=>'manual','nutrition_status'=>'estimated','created_at'=>$now]);
                    $id = (int)$db->insertID();
                    $inventory->opening($id,50);
                } else {
                    $id = (int)$existing['id'];
                    // Preserve established inventory settings, costs and nutrition; never reset ledger balances.
                    $db->table('products')->where('id',$id)->update($data);
                    if ((int)$existing['stock']===0 && !$db->table('inventory_movements')->where('product_id',$id)->countAllResults()) {
                        $inventory->opening($id,(int)$existing['max_stock']);
                    }
                }
                if (!$db->transStatus()) throw new \RuntimeException('Real menu product could not be saved: '.$item['name']);
                $db->transCommit();
            } catch (\Throwable $e) {
                $db->transRollback();
                throw $e;
            }
        }
        // Preserve existing retirement timestamps on reruns, and never delete order history.
        $db->table('products')->whereNotIn('slug',RealMenuCatalog::slugs())->update(['is_available'=>0]);
        $db->table('products')->whereNotIn('slug',RealMenuCatalog::slugs())->where('deleted_at',null)->update(['deleted_at'=>date('Y-m-d H:i:s')]);
    }
}
