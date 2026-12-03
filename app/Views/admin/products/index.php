<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="d-flex flex-column flex-md-row justify-content-between gap-3 mb-4">
    <div><h1 class="h3 section-title fw-bold">Products</h1><p class="text-secondary mb-0">Manage menu details, barcodes, nutrition, pricing, and availability. Stock changes are handled in Inventory.</p></div>
    <div class="d-flex gap-2"><a class="btn btn-outline-secondary" href="<?= base_url('admin/products/labels') ?>"><i class="bi bi-upc-scan me-1"></i>Print labels</a><button class="btn btn-primary" type="button" data-create-product data-bs-toggle="modal" data-bs-target="#productModal"><i class="bi bi-plus-lg me-1"></i>New product</button></div>
</div>
<form id="productLabelsForm" action="<?= base_url('admin/products/labels') ?>" method="get" target="_blank"></form>
<div class="surface-card table-card overflow-hidden"><div class="table-responsive"><table class="table align-middle"><thead><tr><th><input class="form-check-input" type="checkbox" data-select-all-products aria-label="Select all products"></th><th>Product</th><th>SKU / Barcode</th><th>Price</th><th>Stock</th><th>Nutrition</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
<?php foreach ($products as $product): ?><tr>
<td><input class="form-check-input" type="checkbox" name="ids[]" form="productLabelsForm" value="<?= (int) $product['id'] ?>"></td>
<td><div class="d-flex align-items-center gap-3"><?php $image = product_image($product); ?><img src="<?= esc($image['url'], 'attr') ?>" alt="<?= esc($image['alt'], 'attr') ?>" class="rounded" style="width:54px;height:54px;object-fit:cover" width="800" height="600" loading="lazy" decoding="async" data-fallback-src="<?= esc($image['fallback'], 'attr') ?>"><div><div class="fw-semibold"><?= esc($product['name']) ?></div><small class="text-secondary"><?= esc($product['category_name'] ?? '—') ?></small></div></div></td>
<td><div><?= esc($product['sku'] ?: '—') ?></div><small class="text-secondary"><?= esc($product['barcode'] ?: 'No barcode') ?></small></td>
<td class="fw-semibold"><?= format_price($product['price']) ?></td>
<td><?= view('components/stock_gauge', ['product' => $product, 'settings' => $stockSettings]) ?><small class="text-secondary d-block">Reorder at <?= (int) $product['reorder_level'] ?></small></td>
<td><?= $product['calories'] !== null ? esc($product['calories']).' kcal' : '—' ?>
    <?php if (\App\Services\NutritionSourcePolicy::isVerified($product)): ?>
        <span class="badge text-bg-success ms-1" title="<?= esc(\App\Services\NutritionSourcePolicy::label($product['nutrition_source'] ?? null), 'attr') ?>">Verified</span>
    <?php else: ?><span class="badge text-bg-warning ms-1">Unverified</span><?php endif; ?>
</td>
<td><span class="badge <?= $product['is_available'] ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= $product['is_available'] ? ((int)$product['stock'] > 0 ? 'Available' : 'Out of stock') : 'Hidden' ?></span></td>
<td class="text-end action-cell"><div class="table-actions"><?php if ($product['barcode']): ?><button class="btn btn-sm btn-outline-secondary" type="button" data-show-product-qr data-product-url="<?= esc(base_url('menu/'.$product['slug']), 'attr') ?>" title="Menu QR"><i class="bi bi-qr-code"></i></button><?php endif; ?><button class="btn btn-sm btn-outline-success" type="button" title="Verify nutrition" data-verify-nutrition='<?= esc(json_encode(['id'=>$product['id'],'name'=>$product['name'],'source'=>$product['nutrition_source'],'reference'=>$product['nutrition_reference'] ?? null,'verified'=>\App\Services\NutritionSourcePolicy::isVerified($product)]), 'attr') ?>'><i class="bi bi-patch-check"></i></button><button class="btn btn-sm btn-outline-primary" type="button" title="Edit product" aria-label="Edit product" data-bs-toggle="modal" data-bs-target="#productModal" data-edit-product='<?= esc(json_encode($product, JSON_HEX_APOS|JSON_HEX_QUOT), 'attr') ?>'><i class="bi bi-pencil"></i></button><form class="d-inline" data-confirm="Remove this product?" action="<?= base_url('admin/products/'.$product['id'].'/delete') ?>" method="post"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form></div></td>
</tr><?php endforeach; ?>
<?php if (!$products): ?><tr><td colspan="8"><?= view('components/empty', ['icon'=>'bi-cup-straw','message'=>'Add your first menu product.']) ?></td></tr><?php endif; ?>
</tbody></table></div></div>
<div class="mt-3"><button class="btn btn-outline-secondary" type="submit" form="productLabelsForm"><i class="bi bi-printer me-1"></i>Print selected labels</button></div>

<div class="modal fade" id="productModal" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-scrollable"><form class="modal-content" id="productForm" action="<?= base_url('admin/products') ?>" data-base-action="<?= esc(base_url('admin/products'), 'attr') ?>" method="post" enctype="multipart/form-data" data-confirm="Save this product?" data-confirm-title="Save product" data-confirm-label="Save"><?= csrf_field() ?>
<div class="modal-header"><h2 class="modal-title h5">Product details</h2><button class="btn-close" type="button" data-bs-dismiss="modal"></button></div>
<div class="modal-body"><div class="row g-3">
<div class="col-md-7"><label class="form-label">Product name</label><select class="form-select" name="name" required><option value="">Select product</option>
<?php foreach (\App\Services\RealMenuCatalog::CATEGORIES as $slug=>[$label,$order]): ?><optgroup label="<?= esc($label,'attr') ?>"><?php foreach ($catalog as $item): if ($item['category_slug']!==$slug) continue; ?><option value="<?= esc($item['name'],'attr') ?>" data-category-slug="<?= esc($slug,'attr') ?>" data-price="<?= esc($item['price']??'','attr') ?>" data-stock-unit="<?= esc($item['stock_unit'],'attr') ?>"><?= esc($item['name']) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?>
<option value="__other__">Other (new item not in list)</option></select></div>
<div class="col-12" data-custom-name-group hidden><label class="form-label">Custom product name</label><input class="form-control" name="custom_name" maxlength="150" disabled></div>
<div class="col-md-5"><label class="form-label">Category</label><select class="form-select" name="category_id" required><option value="">Select category</option><?php foreach ($categories as $category): ?><option value="<?= (int)$category['id'] ?>" data-slug="<?= esc($category['slug'],'attr') ?>"><?= esc($category['name']) ?></option><?php endforeach; ?></select></div>
<div class="col-12"><label class="form-label">Description</label><textarea class="form-control" name="description" placeholder="e.g. Tender chicken adobo with steamed rice and vegetables."></textarea></div>
<div class="col-md-4"><label class="form-label">Single-piece price (₱)</label><input class="form-control" type="number" step="0.01" min="0" name="price" required></div>
<div class="col-md-4"><label class="form-label">Preset unit cost (₱; blank if unknown)</label><input class="form-control" name="standard_unit_cost" type="number" min="0" step="0.01" placeholder="Uncosted"></div>
<div class="col-md-4"><label class="form-label">Stock unit</label><select class="form-select" name="stock_unit"><option value="pcs">pcs</option><option value="servings">servings</option></select></div>
<div class="col-md-4"><label class="form-label">SKU</label><input class="form-control" name="sku" maxlength="40" pattern="[A-Za-z0-9_-]*" placeholder="e.g. RICE-ADOBO-001"></div>
<div class="col-md-4"><label class="form-label">Barcode</label><div class="input-group"><input class="form-control" name="barcode" maxlength="64" pattern="[A-Za-z0-9_-]*" placeholder="e.g. 4801234567890" data-product-barcode><button class="btn btn-outline-secondary" type="button" data-generate-barcode>Generate</button></div></div>
<div class="col-md-4"><label class="form-label">Reorder level</label><input class="form-control" type="number" min="0" name="reorder_level" value="5" placeholder="e.g. 5" required></div>
<div class="col-md-4"><label class="form-label">Full stock (par level), new products start at this quantity</label><input class="form-control" type="number" min="1" name="max_stock" value="50" required></div>
<div class="col-md-4"><label class="form-label">Product image</label><input class="form-control" type="file" name="image" accept="image/png,image/jpeg,image/webp"></div>
<div class="col-12"><label class="form-label" for="productImageUrl">Image URL (optional, HTTPS: Unsplash, Pexels, Pixabay)</label><input class="form-control" type="url" id="productImageUrl" name="image_url" maxlength="2000" placeholder="https://images.unsplash.com/..." autocomplete="url"><small class="form-text">Uploading a file takes priority over a pasted URL.</small></div>
<div class="col-12 d-flex flex-wrap gap-4"><div class="form-check"><input class="form-check-input" type="checkbox" value="1" name="is_available" id="available" checked><label class="form-check-label" for="available">Available</label></div><div class="form-check"><input class="form-check-input" type="checkbox" value="1" name="is_featured" id="featured"><label class="form-check-label" for="featured">Featured</label></div><div class="form-check"><input class="form-check-input" type="checkbox" value="1" name="is_healthy_choice" id="healthyChoice"><label class="form-check-label" for="healthyChoice">Healthy choice</label></div></div>
<div class="col-12"><button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#nutritionFields"><i class="bi bi-heart me-1"></i>Nutrition facts</button></div>
<div class="col-12 collapse" id="nutritionFields"><div class="border rounded p-3"><div class="row g-3">
<div class="col-md-4"><label class="form-label">Serving size</label><input class="form-control" name="serving_size" maxlength="50" placeholder="e.g. 1 rice meal"></div><div class="col-md-4"><label class="form-label">Calories</label><input class="form-control" type="number" min="0" name="calories" placeholder="e.g. 450"></div><div class="col-md-4"><label class="form-label">Sodium (mg)</label><input class="form-control" type="number" min="0" name="sodium_mg" placeholder="e.g. 650"></div>
<?php foreach (['protein_g'=>'Protein (g)','carbohydrates_g'=>'Carbohydrates (g)','fat_g'=>'Fat (g)','sugar_g'=>'Sugar (g)','fiber_g'=>'Fiber (g)'] as $name=>$label): ?><div class="col-md-4"><label class="form-label"><?= esc($label) ?></label><input class="form-control" type="number" step="0.01" min="0" name="<?= esc($name) ?>" placeholder="e.g. 25"></div><?php endforeach; ?>
<fieldset class="col-md-8"><legend class="form-label fs-6">Allergens (confirm with adviser)</legend><div class="d-flex flex-wrap gap-3"><?php foreach ($allergenOptions as $allergen): ?><label class="form-check-label"><input class="form-check-input" type="checkbox" name="allergen_ids[]" value="<?= (int) $allergen['id'] ?>"> <?= esc($allergen['name']) ?></label><?php endforeach; ?></div><small class="text-secondary">Original unrecognized allergens remain in the legacy record; check the source before approving.</small><small class="d-block mt-2" data-legacy-allergens aria-live="polite"></small></fieldset>
</div><small class="text-secondary">Values are hidden from customers until an admin verifies them against a reliable source.</small></div></div>
</div></div>
<div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Save product</button></div></form></div></div>


<div class="modal fade" id="nutritionVerifyModal" tabindex="-1" aria-labelledby="nutritionVerifyTitle">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form id="nutritionVerifyForm" method="post" data-action-template="<?= esc(base_url('admin/products/{id}/verify-nutrition'), 'attr') ?>">
            <?= csrf_field() ?>
            <div class="modal-header"><h2 class="modal-title h5" id="nutritionVerifyTitle">Verify nutrition</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <p class="small fw-semibold" data-nutrition-product-name></p>
                <label class="form-label" for="nutritionSource">Verified source</label>
                <select class="form-select mb-3" id="nutritionSource" name="nutrition_source" required>
                    <option value="">Choose source</option>
                    <?php foreach (\App\Services\NutritionSourcePolicy::SOURCES as $key => $label): ?><option value="<?= esc($key, 'attr') ?>"><?= esc($label) ?></option><?php endforeach; ?>
                </select>
                <label class="form-label" for="nutritionReference">Source reference</label>
                <textarea class="form-control mb-3" id="nutritionReference" name="nutrition_reference" rows="3" maxlength="500" minlength="5" required></textarea>
                <label class="form-check-label"><input class="form-check-input me-2" type="checkbox" value="1" name="confirm_checked" required> I compared every value with the source</label>
                <p class="small text-secondary mt-3">Use Google Lens on the product's printed nutrition label, or cite FNRI PhilFCT / USDA FoodData Central. Values stay hidden from customers until verified.</p>
            </div>
            <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Close</button><button class="btn btn-success" type="submit">Verify nutrition</button></div>
        </form>
        <form id="nutritionUnverifyForm" method="post" class="px-3 pb-3" data-action-template="<?= esc(base_url('admin/products/{id}/unverify-nutrition'), 'attr') ?>" data-confirm="Remove nutrition verification for this product?" data-confirm-title="Unverify nutrition" data-confirm-label="Unverify" hidden>
            <?= csrf_field() ?><button class="btn btn-outline-warning w-100">Unverify nutrition</button>
        </form>
    </div></div>
</div>

<div class="modal fade" id="productQrModal" tabindex="-1"><div class="modal-dialog modal-sm modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h2 class="modal-title h5">Menu item QR</h2><button class="btn-close" type="button" data-bs-dismiss="modal"></button></div><div class="modal-body text-center"><div data-product-qr-output></div><a class="btn btn-outline-primary mt-3" data-product-qr-link target="_blank" rel="noopener">Open public page</a></div></div></div></div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/vendor/qrcode-generator/qrcode.min.js') ?>"></script>
<script src="<?= base_url('assets/js/admin-products.js') . '?v=20261203-product-edit-fix' ?>"></script>
<?= $this->endSection() ?>
