<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\CategoryModel;
use App\Models\ProductAddonModel;
use App\Models\ProductModel;
use App\Services\AuditLogService;
use App\Services\InventoryService;
use App\Services\MediaStorageService;
use App\Services\NutritionEditPolicy;
use App\Services\NutritionSourcePolicy;
use DomainException;
use Throwable;

class ProductController extends BaseController
{
    public function index(): string
    {
        $products = (new ProductModel())->withCategory();
        (new \App\Services\AllergenService())->attach($products);
        return $this->render('admin/products/index', [
            'products' => $products,
            'catalog' => \App\Services\RealMenuCatalog::all(),
            'stockSettings' => \App\Services\StockLevelPolicy::settings(),
            'allergenOptions' => (new \App\Services\AllergenService())->options(),
            'categories' => (new CategoryModel())->where('is_active', 1)->orderBy('sort_order')->orderBy('name')->findAll(),
        ]);
    }

    public function save(?int $id = null)
    {
        $model = new ProductModel();
        $existing = $id !== null ? $model->find($id) : null;
        if ($id !== null && ! $existing) {
            return redirect()->to('/admin/products')->with('error', 'Product not found.');
        }

        $categoryId = filter_var($this->request->getPost('category_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($categoryId === false || ! (new CategoryModel())->where(['id' => (int) $categoryId, 'is_active' => 1])->first()) {
            return redirect()->to('/admin/products')->withInput()->with('error', 'Select an active product category.');
        }

        $sku = trim((string) $this->request->getPost('sku')) ?: null;
        $barcode = trim((string) $this->request->getPost('barcode')) ?: null;
        if ($barcode !== null && !\App\Services\BarcodeService::valid($barcode)) {
            return redirect()->to('/admin/products')->withInput()->with('error','Invalid EAN-13 / UPC-A check digit.');
        }
        foreach (['sku' => $sku, 'barcode' => $barcode] as $field => $value) {
            if ($value !== null) {
                $owner = (new ProductModel())->withDeleted()->where($field, $value)->first();
                if ($owner && (int) $owner['id'] !== (int) ($id ?? 0)) {
                    return redirect()->to('/admin/products')->withInput()->with('error', ucfirst($field) . ' is already assigned to another product.');
                }
            }
        }

        $reorder = filter_var($this->request->getPost('reorder_level'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $par = filter_var($this->request->getPost('max_stock'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($reorder === false || $par === false || $par < $reorder) {
            return redirect()->to('/admin/products')->withInput()->with('error', 'Full stock must be at least 1 and no less than the reorder level.');
        }

        $initialStock = $id === null ? (int)$par : null;
        $name = trim((string)$this->request->getPost('name'));
        if ($name === '__other__') $name = trim((string)$this->request->getPost('custom_name'));
        if ($name === '') return redirect()->to('/admin/products')->withInput()->with('error', 'Select a product or enter a name.');
        $standardCost = $this->nullablePost('standard_unit_cost');
        $stockUnit = (string)$this->request->getPost('stock_unit');
        if (($standardCost !== null && (!is_numeric($standardCost) || (float)$standardCost < 0))
            || !in_array($stockUnit, ['pcs','servings'], true)) {
            return redirect()->to('/admin/products')->withInput()->with('error','Check the stock unit and standard cost.');
        }
        $data = [
            'stock_unit'=>$stockUnit,'standard_unit_cost'=>$standardCost,
            'bundle_quantity'=>null,'bundle_price'=>null,
            'category_id' => (int) $categoryId,
            'name' => $name,
            'slug' => url_title($name, '-', true),
            'sku' => $sku,
            'barcode' => $barcode,
            'description' => trim((string) $this->request->getPost('description')),
            'price' => $this->request->getPost('price'),
            'reorder_level' => $reorder,
            'max_stock' => $par,
            'serving_size' => $this->nullablePost('serving_size'),
            'calories' => $this->nullablePost('calories'),
            'protein_g' => $this->nullablePost('protein_g'),
            'carbohydrates_g' => $this->nullablePost('carbohydrates_g'),
            'fat_g' => $this->nullablePost('fat_g'),
            'sugar_g' => $this->nullablePost('sugar_g'),
            'fiber_g' => $this->nullablePost('fiber_g'),
            'sodium_mg' => $this->nullablePost('sodium_mg'),
            // Legacy column is preserved for rollback and legacy tokens; pivot is authoritative.
            'is_healthy_choice' => $this->request->getPost('is_healthy_choice') ? 1 : 0,
            'is_available' => $this->request->getPost('is_available') ? 1 : 0,
            'is_featured' => $this->request->getPost('is_featured') ? 1 : 0,
            'image' => $existing['image'] ?? null,
        ];
        if ($id === null) {
            $data['stock'] = 0; // InventoryService exclusively posts the opening stock.
        }

        $imageUrl = trim((string) $this->request->getPost('image_url'));
        $image = $this->request->getFile('image');
        $uploadSupplied = $image && $image->getError() !== UPLOAD_ERR_NO_FILE;
        if (! $uploadSupplied && $imageUrl !== '') {
            $host = strtolower((string) parse_url($imageUrl, PHP_URL_HOST));
            $scheme = strtolower((string) parse_url($imageUrl, PHP_URL_SCHEME));
            if (mb_strlen($imageUrl) > 2000 || ! $this->validate(['image_url' => 'valid_url_strict|max_length[2000]'])
                || $scheme !== 'https' || ! in_array($host, ['images.unsplash.com','images.pexels.com','cdn.pixabay.com'], true)
                || ! filter_var($imageUrl, FILTER_VALIDATE_URL)) {
                return redirect()->to('/admin/products')->withInput()->with('error', 'Image URL must use HTTPS on an allowed image host and contain no more than 2000 characters.');
            }
            $data['image'] = $imageUrl;
        }
        $newImagePath = null;
        $media = new MediaStorageService();
        if ($image && $image->getError() !== UPLOAD_ERR_NO_FILE) {
            $maxKb = (int) env('UPLOAD_MAX_SIZE_MB', 5) * 1024;
            $imageRule = "is_image[image]|mime_in[image,image/png,image/jpeg,image/webp]|max_size[image,{$maxKb}]|max_dims[image,2400,2400]";
            if (! $image->isValid() || $image->hasMoved() || ! $this->validate(['image' => $imageRule])) {
                return redirect()->to('/admin/products')->withInput()->with('errors', $this->validator?->getErrors() ?: ['image' => 'The product image is invalid.']);
            }
            try {
                if (extension_loaded('gd')) {
                    // Keep the validated original in case GD fails while writing the temp file.
                    $original = @file_get_contents($image->getTempName());
                    if ($original !== false) {
                        try {
                            if (! \Config\Services::image()->withFile($image->getTempName())->resize(800, 600, true)->save($image->getTempName())) {
                                throw new \RuntimeException('Unable to save the resized product image.');
                            }
                        } catch (Throwable $exception) {
                            if (@file_put_contents($image->getTempName(), $original) !== strlen($original)) {
                                throw new \RuntimeException('Unable to restore the original uploaded product image.', 0, $exception);
                            }
                            log_message('warning', 'Product image resize failed; keeping the original: {message}', ['message' => $exception->getMessage()]);
                        }
                        unset($original);
                    }
                }
                $newImagePath = $media->store($image, 'products');
                $data['image'] = $newImagePath;
            } catch (Throwable $exception) {
                log_message('error', 'Product media upload failed: {message}', ['message' => $exception->getMessage()]);
                return redirect()->to('/admin/products')->withInput()->with('error', 'The product image could not be uploaded.');
            }
        }

        $db = db_connect();
        $db->transBegin();
        try {
            if ($id !== null) {
                $locked = $db->query('SELECT * FROM products WHERE id=? FOR UPDATE', [$id])->getRowArray();
                if (! $locked) {
                    throw new \DomainException('Product not found.');
                }
                $hasRecipe = $db->table('product_recipes')->where('product_id', $id)->countAllResults() > 0;
                $data = NutritionEditPolicy::apply($locked, $data, $hasRecipe);
                $ok = $model->update($id, $data);
                $productId = $id;
            } else {
                $ok = $model->insert($data, true);
                $productId = (int) $ok;
            }
            if (! $ok) {
                throw new \DomainException(implode(' ', $model->errors()) ?: 'Product validation failed.');
            }
            if ($id === null) {
                (new InventoryService($db))->opening($productId, (int) $initialStock, (int) (session()->get('user')['id'] ?? 0));
            }
            $allergenService = new \App\Services\AllergenService($db);
            $oldIds = [];
            if ($id !== null) {
                $oldIds = array_map('intval', array_column(
                    $db->table('product_allergens')->select('allergen_id')->where('product_id',$productId)->get()->getResultArray(), 'allergen_id'
                ));
            }
            $newIds = $allergenService->sync($productId, (array) $this->request->getPost('allergen_ids'));
            (new AuditLogService($db))->recordChange('product_allergens_updated', 'product', $productId,
                ['allergen_ids' => $oldIds], ['allergen_ids' => $newIds]);
            $newProduct = $model->find($productId);
            (new AuditLogService($db))->recordChange($id===null?'product_created':'product_updated','product',$productId,$locked??[],$newProduct??[]);
            if (! $db->transStatus()) {
                throw new \RuntimeException('Unable to save the product.');
            }
            $db->transCommit();
        } catch (Throwable $exception) {
            $db->transRollback();
            $media->delete($newImagePath);
            return redirect()->to('/admin/products')->withInput()->with('error', $exception->getMessage());
        }

        if ($data['image'] !== ($existing['image'] ?? null) && ! empty($existing['image'])) {
            $media->delete((string) $existing['image']);
        }
        return redirect()->to('/admin/products')->with('success', 'Product saved.');
    }

    public function verifyNutrition(int $id)
    {
        $db = db_connect();
        $db->transBegin();
        try {
            $product = $db->query('SELECT * FROM products WHERE id=? AND deleted_at IS NULL FOR UPDATE', [$id])->getRowArray();
            if (! $product) throw new DomainException('Product not found.');
            if ($db->table('product_recipes')->where('product_id', $id)->countAllResults() > 0) {
                throw new DomainException('This product has a recipe. Verify its nutrition in Food Costing.');
            }
            $source = (string) $this->request->getPost('nutrition_source');
            $reference = trim((string) $this->request->getPost('nutrition_reference'));
            if (! array_key_exists($source, NutritionSourcePolicy::SOURCES)) throw new DomainException('Select an approved nutrition source.');
            if (mb_strlen($reference) < 5 || mb_strlen($reference) > 500) throw new DomainException('Enter a source reference between 5 and 500 characters.');
            if ($this->request->getPost('confirm_checked') !== '1') throw new DomainException('Confirm that you compared every value with the source.');
            $missing = [];
            foreach (NutritionSourcePolicy::REQUIRED_FIELDS as $field) {
                if ($product[$field] === null || trim((string) $product[$field]) === '') $missing[] = $field;
            }
            if ($missing) throw new DomainException('Fill these nutrition fields in the product form first: ' . implode(', ', $missing) . '.');
            $db->table('products')->where('id', $id)->update([
                'nutrition_source' => $source, 'nutrition_reference' => $reference,
                'nutrition_status' => 'verified', 'nutrition_verified_by' => (int) (session()->get('user')['id'] ?? 0),
                'nutrition_verified_at' => date('Y-m-d H:i:s'),
            ]);
            (new AuditLogService($db))->record('nutrition_verified', 'product', $id, ['source' => $source], (int) (session()->get('user')['id'] ?? 0));
            if (! $db->transStatus()) throw new \RuntimeException('Unable to verify nutrition.');
            $db->transCommit();
            return redirect()->to('/admin/products')->with('success', 'Nutrition verified.');
        } catch (DomainException $exception) {
            $db->transRollback();
            return redirect()->to('/admin/products')->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            $db->transRollback();
            log_message('error', 'Nutrition verification failed: {message}', ['message' => $exception->getMessage()]);
            return redirect()->to('/admin/products')->with('error', 'Nutrition could not be verified right now.');
        }
    }

    public function unverifyNutrition(int $id)
    {
        $db = db_connect();
        $db->transBegin();
        try {
            $product = $db->query('SELECT * FROM products WHERE id=? AND deleted_at IS NULL FOR UPDATE', [$id])->getRowArray();
            if (! $product) throw new DomainException('Product not found.');
            $db->table('products')->where('id', $id)->update([
                'nutrition_status' => 'estimated', 'nutrition_verified_by' => null, 'nutrition_verified_at' => null,
            ]);
            (new AuditLogService($db))->record('nutrition_unverified', 'product', $id, [], (int) (session()->get('user')['id'] ?? 0));
            if (! $db->transStatus()) throw new \RuntimeException('Unable to unverify nutrition.');
            $db->transCommit();
            return redirect()->to('/admin/products')->with('success', 'Nutrition verification removed.');
        } catch (DomainException $exception) {
            $db->transRollback();
            return redirect()->to('/admin/products')->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            $db->transRollback();
            log_message('error', 'Nutrition unverify failed: {message}', ['message' => $exception->getMessage()]);
            return redirect()->to('/admin/products')->with('error', 'Nutrition could not be updated right now.');
        }
    }

    public function labels(): string
    {
        $ids = array_values(array_filter(array_map('intval', (array) $this->request->getGet('ids'))));
        $model = new ProductModel();
        $products = $ids ? $model->whereIn('id', $ids)->findAll() : $model->where('barcode IS NOT NULL', null, false)->findAll();
        return $this->render('admin/products/labels', ['title' => 'Print product labels', 'products' => $products]);
    }

    public function delete(int $id)
    {
        $model = new ProductModel();
        $product = $model->find($id);
        if (! $product) {
            return redirect()->to('/admin/products')->with('error', 'Product not found.');
        }
        $db=db_connect();$db->transBegin();
        try {
            $row=$db->query('SELECT id FROM products WHERE id=? FOR UPDATE',[$id])->getRowArray();
            if(!$row)throw new \DomainException('Product not found.');
            $deleted=$model->delete($id);
            if(!$deleted)throw new \RuntimeException('Product removal failed.');
            (new AuditLogService($db))->record('product_deleted','product',$id,['product_id'=>$id]);
            $db->transCommit();
        }catch(Throwable $exception){$db->transRollback();$deleted=false;}
        if ($deleted && ! empty($product['image'])) {
            (new MediaStorageService())->delete((string) $product['image']);
        }
        return $deleted
            ? redirect()->to('/admin/products')->with('success', 'Product removed.')
            : redirect()->to('/admin/products')->with('error', 'The product could not be removed.');
    }

    private function nullablePost(string $key): mixed
    {
        $value = trim((string) $this->request->getPost($key));
        return $value === '' ? null : $value;
    }
}
