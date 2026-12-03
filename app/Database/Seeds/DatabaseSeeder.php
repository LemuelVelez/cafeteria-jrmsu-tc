<?php

namespace App\Database\Seeds;

use App\Services\NutritionCatalogAudit;
use App\Services\RealMenuCatalog;
use App\Services\DemoProductNutritionCatalog;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Single source of truth for application seed order.
     *
     * @var list<string>
     */
    public const SEEDERS = [
        'UserSeeder',
        'CategorySeeder',
        'ProductSeeder',
        // Independent, approved product recipes must run BEFORE legacy catalog seeders.
        'ChickenAdoboRiceSeeder',
        'PorkSisigRiceSeeder',
        'FriedChickenMealSeeder',
        'CheeseBurgerSeeder',
        'CrispyFriesSeeder',
        'IcedSpanishLatteSeeder',
        'HotAmericanoSeeder',
        'CalamansiJuiceSeeder',
        // Populate incomplete core menu recipes with visibly unverified DEMO
        // previews only outside production, after any real approved recipes.
        'DemoRecipePreviewSeeder',
        'IngredientSeeder',
        'RecipeSeeder',
        'SettingSeeder',
        'OperationalSettingsSeeder',
        'NotificationSeeder',
        'RealMenuCategorySeeder',
        'RealMenuProductSeeder',
        'ReportSignatorySettingsSeeder',
    ];

    /**
     * Seeders deliberately excluded from `php spark seed` and `php spark populate`.
     * They may be run only by an explicit `php spark db:seed Name` command.
     * Keep this list separate from SEEDERS to prevent accidental data creation.
     *
     * @var list<string>
     */
    public const EXPLICIT_ONLY_SEEDERS = [
        'CounterItemCatalogSeeder',
        'CafeteriaMenuCatalogSeeder',
        'RandomNutritionSeeder',
        'PromoSeeder',
    ];

    /**
     * @return list<string>
     */
    public static function seeders(): array
    {
        return self::SEEDERS;
    }

    /**
     * Legacy bulk imports stay in SEEDERS for recognition/history only. The
     * independent product seeders supersede them and may never be replayed.
     * Missing kitchen-approved recipes are OPTIONAL for standard application
     * setup; strict acceptance still requires all eight.
     *
     * @return list<string>
     */
    public static function requiredSeeders(): array
    {
        return array_values(array_filter(self::SEEDERS, static fn (string $seeder): bool =>
            ! isset(DemoProductNutritionCatalog::SEEDERS[$seeder])
            && ! in_array($seeder, ['IngredientSeeder', 'RecipeSeeder'], true)
            && ($seeder !== 'DemoRecipePreviewSeeder' || ENVIRONMENT !== 'production')));
    }

    /**
     * Select approved independent recipes without marking missing recipes as
     * applied. The two legacy bulk seeders are never selected, even in strict
     * mode: previous seeder_runs entries remain untouched.
     *
     * @param list<string> $readySlugs
     * @return list<string>
     */
    public static function runnableSeeders(array $readySlugs, bool $strict = false): array
    {
        $allowed = array_fill_keys($readySlugs, true);
        return array_values(array_filter(self::SEEDERS, static function (string $seeder) use ($allowed, $strict): bool {
            if (in_array($seeder, ['IngredientSeeder', 'RecipeSeeder'], true)
                || ($seeder === 'DemoRecipePreviewSeeder' && ENVIRONMENT === 'production')) {
                return false;
            }
            $slug = DemoProductNutritionCatalog::slugForSeeder($seeder);
            return $slug === null || $strict || isset($allowed[$slug]);
        }));
    }

    /**
     * Files that have neither a default registry entry nor a deliberate
     * manual-only exception must still fail the seeding preflight.
     *
     * @param list<string> $existingSeeders
     * @return list<string>
     */
    public static function unregisteredSeeders(array $existingSeeders): array
    {
        return array_values(array_diff($existingSeeders, self::SEEDERS, self::EXPLICIT_ONLY_SEEDERS));
    }

    /**
     * Detects seeders that were already applied before seeder_runs tracking
     * existed. This lets upgraded databases adopt current seeders as existing
     * instead of executing them again.
     */
    public static function isSatisfied(string $seeder, BaseConnection $db): bool
    {
        return match ($seeder) {
            'UserSeeder' => self::hasAllValues($db, 'users', 'email', [
                'admin@jrmsu.edu.ph',
                'cashier@jrmsu.edu.ph',
                'rider@jrmsu.edu.ph',
                'customer@jrmsu.edu.ph',
            ]),
            'CategorySeeder' => self::hasAllValues($db, 'categories', 'slug', [
                'rice-meals',
                'snacks',
                'coffee',
                'cold-drinks',
            ]),
            'ProductSeeder' => self::productSeedIsSatisfied($db),
            'ChickenAdoboRiceSeeder' => DemoProductNutritionCatalog::isSatisfied($db, 'chicken-adobo-rice'),
            'PorkSisigRiceSeeder' => DemoProductNutritionCatalog::isSatisfied($db, 'pork-sisig-rice'),
            'FriedChickenMealSeeder' => DemoProductNutritionCatalog::isSatisfied($db, 'fried-chicken-meal'),
            'CheeseBurgerSeeder' => DemoProductNutritionCatalog::isSatisfied($db, 'cheese-burger'),
            'CrispyFriesSeeder' => DemoProductNutritionCatalog::isSatisfied($db, 'crispy-fries'),
            'IcedSpanishLatteSeeder' => DemoProductNutritionCatalog::isSatisfied($db, 'iced-spanish-latte'),
            'HotAmericanoSeeder' => DemoProductNutritionCatalog::isSatisfied($db, 'hot-americano'),
            'CalamansiJuiceSeeder' => DemoProductNutritionCatalog::isSatisfied($db, 'calamansi-juice'),
            'DemoRecipePreviewSeeder' => DemoRecipePreviewSeeder::coverage($db) === count(DemoRecipePreviewSeeder::EXAMPLES),
            'IngredientSeeder' => self::ingredientSeedIsSatisfied($db),
            'RecipeSeeder' => self::recipeSeedIsSatisfied($db),
            'SettingSeeder' => self::hasAllValues($db, 'settings', 'setting_key', [
                'cafeteria_name',
                'delivery_fee',
                'operating_hours',
                'contact_number',
                'pickup_enabled',
                'delivery_enabled',
                'email_order_notifications',
            ]),
            'OperationalSettingsSeeder' => self::hasAllValues($db, 'settings', 'setting_key', array_keys(OperationalSettingsSeeder::DEFAULTS)),
            'NotificationSeeder' => self::notificationSeedIsSatisfied($db),
            'RealMenuCategorySeeder' => $db->table('categories')->whereIn('slug',array_keys(RealMenuCatalog::CATEGORIES))->where('is_active',1)->where('deleted_at',null)->countAllResults() === count(RealMenuCatalog::CATEGORIES),
            'RealMenuProductSeeder' => self::realMenuProductsSatisfied($db),
            'ReportSignatorySettingsSeeder' => self::hasAllValues($db,'settings','setting_key',array_keys(ReportSignatorySettingsSeeder::DEFAULTS)),
            default => false,
        };
    }

    public function run(): void
    {
        // Direct CodeIgniter seeding must match the normal CLI selection:
        // required application data plus only explicitly kitchen-approved
        // individual recipes. Never run either deprecated bulk seeder.
        $ingredients = IngredientSeeder::rows();
        $recipes = RecipeSeeder::rows();
        $worksheet = DemoProductNutritionCatalog::worksheet();
        $ready = [];
        foreach (DemoProductNutritionCatalog::SEEDERS as $slug) {
            if (DemoProductNutritionCatalog::assess($slug, $ingredients, $recipes, $worksheet)['ready']) {
                $ready[] = $slug;
            }
        }
        foreach (self::runnableSeeders($ready) as $seeder) {
            $this->call($seeder);
        }
    }

    /**
     * @param list<string> $values
     */
    private static function hasAllValues(BaseConnection $db, string $table, string $column, array $values): bool
    {
        if (! $db->tableExists($table) || $values === []) {
            return false;
        }

        $count = $db->table($table)
            ->whereIn($column, $values)
            ->countAllResults();

        return $count === count($values);
    }

    private static function realMenuProductsSatisfied(BaseConnection $db): bool
    {
        $slugs = RealMenuCatalog::slugs();
        $row = $db->table('products p')->select('COUNT(DISTINCT p.id) AS matched', false)
            ->join('inventory_movements m','m.product_id=p.id')->whereIn('p.slug',$slugs)
            ->where('p.deleted_at',null)->get()->getRowArray();
        return (int)($row['matched']??0) === count($slugs);
    }

    private static function productSeedIsSatisfied(BaseConnection $db): bool
    {
        $slugs = [
            'chicken-adobo-rice',
            'pork-sisig-rice',
            'fried-chicken-meal',
            'cheese-burger',
            'crispy-fries',
            'iced-spanish-latte',
            'hot-americano',
            'calamansi-juice',
        ];

        if (! self::hasAllValues($db, 'products', 'slug', $slugs)
            || ! $db->tableExists('product_addons')
            || ! $db->tableExists('inventory_movements')) {
            return false;
        }

        $addonNames = ['Extra Rice', 'Extra Egg', 'Extra Espresso Shot', 'Cheese Dip'];
        $addonCount = $db->table('product_addons')
            ->whereIn('name', $addonNames)
            ->countAllResults();
        if ($addonCount < count($addonNames)) {
            return false;
        }

        $productIds = array_column(
            $db->table('products')->select('id')->whereIn('slug', $slugs)->get()->getResultArray(),
            'id',
        );
        if (count($productIds) !== count($slugs)) {
            return false;
        }

        // Do not combine Query Builder's countAllResults() with GROUP BY here.
        // MySQL's ONLY_FULL_GROUP_BY mode can cause CodeIgniter to emit a grouped
        // count query that still selects a non-grouped primary key. Counting the
        // distinct seeded product IDs is equivalent and is safe in strict mode.
        $openingRow = $db->table('inventory_movements')
            ->select('COUNT(DISTINCT product_id) AS seeded_products', false)
            ->whereIn('product_id', $productIds)
            ->where('movement_type', 'opening')
            ->get()
            ->getRowArray();
        $openingCount = (int) ($openingRow['seeded_products'] ?? 0);

        return $openingCount === count($productIds);
    }

    private static function ingredientSeedIsSatisfied(BaseConnection $db): bool
    {
        if (! NutritionCatalogAudit::assess(IngredientSeeder::rows(), RecipeSeeder::rows())['ready']) return false;
        if (! $db->tableExists('ingredients') || ! $db->tableExists('ingredient_movements')) return false;
        $rows = IngredientSeeder::rows();
        // An empty source catalog is not a successfully applied seeder. The team
        // must supply real nutrient references before this can be satisfied.
        if ($rows === []) return false;
        foreach ($rows as $ingredient) {
            $record = $db->table('ingredients')->select('id')->where('name', $ingredient['name'])->get()->getRowArray();
            if (! $record) return false;
            if ($ingredient['opening_stock'] > 0 && ! $db->table('ingredient_movements')
                    ->where(['ingredient_id' => $record['id'], 'movement_type' => 'opening'])->countAllResults()) return false;
        }
        return true;
    }

    private static function recipeSeedIsSatisfied(BaseConnection $db): bool
    {
        if (! NutritionCatalogAudit::assess(IngredientSeeder::rows(), RecipeSeeder::rows())['ready']) return false;
        if (! $db->tableExists('product_recipes')) return false;
        $rows = RecipeSeeder::rows();
        if ($rows === []) return false;
        foreach ($rows as $recipe) {
            $product = $db->table('products')->select('id')->where('slug', $recipe['product_slug'])->get()->getRowArray();
            if (! $product || ! $db->table('product_recipes')->where('product_id', $product['id'])->countAllResults()) return false;
        }
        return true;
    }

    private static function notificationSeedIsSatisfied(BaseConnection $db): bool
    {
        if (! $db->tableExists('users') || ! $db->tableExists('notifications')) {
            return false;
        }

        $userCount = $db->table('users')->countAllResults();
        if ($userCount === 0) {
            return false;
        }

        $notifiedUsers = $db->table('notifications')
            ->select('user_id')
            ->where('type', 'demo_ready')
            ->groupBy('user_id')
            ->get()
            ->getNumRows();

        return $notifiedUsers >= $userCount;
    }
}
