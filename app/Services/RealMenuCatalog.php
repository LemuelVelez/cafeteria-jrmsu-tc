<?php
namespace App\Services;

final class RealMenuCatalog
{
    public const CATEGORIES = [
        'snacks'=>['Snacks',1],
        'cold-drinks'=>['Cold Drinks',2],
        'desserts'=>['Desserts',3],
        'rice-meals'=>['Rice Meals',4],
    ];
    public const PRODUCTS = [
        'snacks' => [
            ['Banana Cue','pcs',10], ['Chikalang (₱10)','pcs',10], ['Chikalang (₱15)','pcs',15],
            ['Butchi','pcs',5], ['Egg Sandwich','pcs',15], ['Donut','pcs',10], ['Torta','pcs',15],
            ['Puto Maya','pcs',10], ['Maja','pcs',10], ['Turon','pcs',5], ['Lomi','servings',20],
        ],
        'cold-drinks' => [
            ['C2','pcs',20], ['Mismo','pcs',25], ['Sting','pcs',25], ['Mountain Dew','pcs',25],
            ['Kalamansi Juice','pcs',30], ['Coke 1L','pcs',60],
            ["Nature's Spring 350ml",'pcs',10], ["Nature's Spring 1000ml",'pcs',25],
        ],
        'desserts' => [
            ['Mango Tapioca','pcs',35], ['Mango Float','pcs',35], ['Cake','pcs',50],
            ['Ice Cream 750ml','pcs',null], ['Cornetto','pcs',25], ['Ice Drop','pcs',14],
        ],
        'rice-meals' => [
            ['Fried Chicken','pcs',35], ['Adobong Atay with Egg','servings',35], ['Paksiw na Isda','servings',35],
            ['Tinulang Isda','servings',35], ['Boiled Egg','pcs',15], ['Sunny-Side Up Egg','pcs',15],
            ['Pork Paklay','servings',50], ['Sotanghon','servings',30], ['Bihon','servings',20],
            ['Chicken Caldereta','servings',35], ['Pork Menudo','servings',50], ['Chicken Menudo','servings',35],
            ['Chopsuey','servings',25], ['Ginisang Ampalaya','servings',20], ['Ginisang Talong','servings',20],
            ['Pinakbet','servings',20], ['Agar-Agar','pcs',20], ['Adobong Kangkong','servings',20],
            ['Sinigang na Baboy','servings',50], ['Sinigang na Bangus','servings',35],
            ['Ginataang Nangka','servings',20], ['Rice','servings',15],
        ],
    ];

    public static function all(): array
    {
        helper('url');
        $rows = [];
        foreach (self::PRODUCTS as $category => $items) {
            foreach ($items as [$name,$unit,$price]) {
                $rows[] = ['name'=>$name,'slug'=>url_title($name,'-',true),'category_slug'=>$category,'stock_unit'=>$unit,'price'=>$price];
            }
        }
        return $rows;
    }

    public static function slugs(): array
    {
        return array_column(self::all(),'slug');
    }
}
