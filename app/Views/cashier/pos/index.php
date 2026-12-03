<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$paymentModes = payment_modes();
$orderingEnabled = $pickupEnabled || $deliveryEnabled;
$defaultOrderType = $pickupEnabled ? 'pickup' : 'delivery';
$defaultPaymentMode = $paymentModes[$defaultOrderType];
?>
<div class="d-flex flex-column flex-md-row justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 section-title fw-bold">Point of sale</h1>
        <p class="text-secondary mb-0">Create a pickup or delivery order with cash collection on receipt.</p>
    </div>
    <a class="btn btn-outline-primary align-self-start" href="<?= base_url('cashier/orders') ?>">
        <i class="bi bi-receipt me-1"></i>View orders
    </a>
</div>

<div class="row g-4">
    <div class="col-xl-8">
        <div class="surface-card p-3 mb-3">
            <label class="form-label fw-semibold" for="posBarcode"><i class="bi bi-upc-scan me-1"></i>Scan barcode / order QR</label>
            <input class="form-control form-control-lg" id="posBarcode" type="text" autocomplete="off" data-no-icon data-pos-barcode data-camera-scan placeholder="Scan barcode then press Enter" autofocus>
            <div class="scan-actions mt-2" data-scan-actions></div>
            <div class="form-text" data-pos-scan-feedback>USB/Bluetooth scanners are supported. Product barcodes add directly to the order; staff order QR URLs open verification.</div>
        </div>
        <div class="position-relative mb-3"><div class="input-group">
            <span class="input-group-text"><i class="bi bi-search" aria-hidden="true"></i></span>
            <input class="form-control" type="search" data-product-search data-product-search-mode="filter" autocomplete="off" data-pos-search placeholder="e.g. Chicken adobo or iced coffee" aria-label="Search products">
        </div></div>
        <div class="d-flex flex-wrap gap-2 mb-3" data-category-filters>
            <button class="btn btn-sm btn-primary" type="button" data-category="all">All</button>
            <?php foreach ($categories as $category): ?>
                <button class="btn btn-sm btn-outline-secondary" type="button" data-category="<?= esc($category['id'], 'attr') ?>">
                    <?= esc($category['name']) ?>
                </button>
            <?php endforeach; ?>
        </div>

        <div class="row g-3">
            <?php foreach ($products as $product): ?>
                <div class="col-6 col-md-4 col-xl-3" data-product-column data-category-id="<?= esc($product['category_id'], 'attr') ?>">
                    <article
                        class="product-card bg-white p-3 h-100"
                        data-product-card
                        data-product-id="<?= esc($product['id'], 'attr') ?>"
                        data-product-name="<?= esc($product['name'], 'attr') ?>"
                        data-bundle-quantity="<?= (int)($product['bundle_quantity']??0) ?>"
                    data-bundle-price="<?= esc((string)($product['bundle_price']??''),'attr') ?>"
                    data-product-price="<?= esc($product['price'], 'attr') ?>"
                        data-product-stock="<?= esc($product['stock'], 'attr') ?>"
                        data-product-image="<?= esc(product_image($product)['url'], 'attr') ?>"
                    >
                        <?php $image = product_image($product); ?>
                        <img class="product-image pos-product-image rounded mb-3" src="<?= esc($image['url'], 'attr') ?>" alt="<?= esc($image['alt'], 'attr') ?>" width="480" height="360" loading="lazy" decoding="async" data-fallback-src="<?= esc($image['fallback'], 'attr') ?>">
                        <div class="d-flex justify-content-between gap-2">
                            <h2 class="h6 fw-bold mb-1"><?= esc($product['name']) ?></h2>
                            <span class="price text-nowrap"><?= !empty($product['bundle_quantity']) ? esc(\App\Services\BundlePricePolicy::label($product)) : format_price($product['price']) ?></span>
                        </div>
                        <small class="text-secondary">Stock: <?= esc($product['stock']) ?></small>
                        <?php if (! empty($addons[$product['id']])): ?>
                            <div class="product-addons mt-3">
                                <div class="product-addons-title"><span>Add-ons</span><i class="bi bi-plus-circle" aria-hidden="true"></i></div>
                                <div class="product-addon-list">
                                    <?php foreach ($addons[$product['id']] as $addon): ?>
                                        <div class="form-check product-addon-option">
                                            <input
                                                class="form-check-input"
                                                type="checkbox"
                                                data-addon
                                                value="<?= esc($addon['id'], 'attr') ?>"
                                                data-name="<?= esc($addon['name'], 'attr') ?>"
                                                data-price="<?= esc($addon['price'], 'attr') ?>"
                                                id="pos-addon-<?= esc($addon['id'], 'attr') ?>"
                                            >
                                            <label class="form-check-label" for="pos-addon-<?= esc($addon['id'], 'attr') ?>">
                                                <span><?= esc($addon['name']) ?></span>
                                                <small>+<?= format_price($addon['price']) ?></small>
                                            </label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                        <input type="hidden" data-quantity value="1">
                        <button class="btn btn-primary w-100 mt-3" type="button" data-add-product>
                            <i class="bi bi-plus-lg"></i> Add
                        </button>
                    </article>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="surface-card p-4 cart-sticky">
            <h2 class="h5 section-title fw-bold">Current order</h2>
            <div data-pos-rows></div>

            <form
                data-pos-form
                class="mt-3"
                data-payment-modes="<?= esc(json_encode($paymentModes, JSON_THROW_ON_ERROR), 'attr') ?>"
                data-delivery-fee="<?= esc((string) $deliveryFee, 'attr') ?>"
                data-order-endpoint="<?= esc(base_url('api/orders'), 'attr') ?>"
                data-orders-url="<?= esc(base_url('cashier/orders'), 'attr') ?>"
            >
                <div class="mb-3">
                    <label class="form-label" for="pos-customer">Customer</label>
                    <select class="form-select" id="pos-customer" name="customer_id">
                        <option value="">Walk-in customer</option>
                        <?php foreach ($customers as $customer): ?>
                            <option value="<?= esc($customer['id'], 'attr') ?>"><?= esc($customer['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label" for="pos-order-type">Order type</label>
                        <select class="form-select" id="pos-order-type" name="order_type" data-pos-order-type required <?= $orderingEnabled ? '' : 'disabled' ?>>
                            <?php if ($pickupEnabled): ?><option value="pickup">Pickup</option><?php endif; ?>
                            <?php if ($deliveryEnabled): ?><option value="delivery">Delivery</option><?php endif; ?>
                            <?php if (! $orderingEnabled): ?><option value="">Ordering unavailable</option><?php endif; ?>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="pos-payment">Payment mode</label>
                        <input class="form-control" id="pos-payment" data-pos-payment-label value="<?= esc($defaultPaymentMode['label']) ?>" readonly>
                        <input type="hidden" name="payment_method" data-pos-payment-method value="<?= esc($defaultPaymentMode['value'], 'attr') ?>">
                    </div>
                </div>

                <div class="mt-3" data-pos-delivery-fields hidden>
                    <label class="form-label" for="pos-delivery-address">Delivery address</label>
                    <textarea
                        class="form-control"
                        id="pos-delivery-address"
                        name="delivery_address"
                        rows="2"
                        minlength="5"
                        maxlength="1000"
                        placeholder="e.g. Building A, Dormitory 2, or campus landmark"
                    ></textarea>
                </div>

                <?php if ($hasActivePromos): ?><div class="mt-3">
                    <label class="form-label" for="pos-promo">Promo code</label>
                    <input class="form-control text-uppercase" id="pos-promo" name="promo_code" maxlength="40" placeholder="Enter promo code">
                </div><?php endif; ?>

                <label class="visually-hidden" for="pos-notes">Order notes</label>
                <textarea class="form-control mt-3" id="pos-notes" name="notes" maxlength="1000" placeholder="e.g. No onions; call on arrival"></textarea>
            </form>

            <div class="d-flex justify-content-between h5 mt-4">
                <span>Total</span>
                <span class="price" data-pos-total>₱0.00</span>
            </div>
            <?php if (! $orderingEnabled): ?>
                <div class="alert alert-warning">Pickup and delivery ordering are currently unavailable.</div>
            <?php endif; ?>
            <button class="btn btn-primary btn-lg w-100" type="button" data-pos-submit <?= $orderingEnabled ? '' : 'disabled' ?>>Complete order</button>
        </div>
    </div>
</div>
<div class="modal fade" id="posQueueModal" tabindex="-1" aria-labelledby="posQueueTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content text-center"><div class="modal-header"><h2 class="modal-title h5" id="posQueueTitle">Order created</h2></div><div class="modal-body"><p class="mb-2">Tell the customer their queue number</p><div class="display-1 fw-bold text-primary" data-pos-queue-number>—</div><p class="small text-secondary" data-pos-order-number></p></div><div class="modal-footer justify-content-center"><button class="btn btn-primary btn-lg" type="button" data-pos-continue>Continue to orders</button></div></div></div></div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/pos.js') . '?v=20261124-corrections' ?>"></script>
<script src="<?= base_url('assets/js/product-search-dropdown.js') . '?v=20261124-corrections' ?>"></script>
<script src="<?= base_url('assets/js/camera-scan.js') . '?v=20261020c' ?>"></script>
<?= $this->endSection() ?>
