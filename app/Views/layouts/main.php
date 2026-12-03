<?php
$user = $currentUser ?? session()->get('user');
$role = $user['role'] ?? 'customer';
$path = service('uri')->getPath();
$menus = [
    'admin' => [
        ['/admin/dashboard', 'bi-grid-1x2', 'Dashboard'], ['/admin/products', 'bi-cup-straw', 'Products'], ['/admin/inventory', 'bi-box-seam', 'Inventory'], ['/admin/categories', 'bi-tags', 'Categories'], ['/admin/orders', 'bi-receipt', 'Orders'], ['/queue-board', 'bi-display', 'Queue display'], ['/admin/users', 'bi-person-badge', 'Users'], ['/admin/customers', 'bi-people', 'Customers'], ['/admin/riders', 'bi-bicycle', 'Riders'], ['/admin/costing', 'bi-calculator', 'Product costing'], ['/admin/menu/poster', 'bi-image', 'Menu poster'], ['/admin/reports', 'bi-bar-chart', 'Reports'], ['/admin/reports/inventory-sales', 'bi-file-earmark-word', 'Inventory & Sales Report'], ['/admin/cash-count', 'bi-cash-coin', 'Cash count'], ['/admin/on-call', 'bi-clock', 'On-call wages'], ['/admin/sms-reports', 'bi-chat-left-text', 'SMS Reports'], ['/admin/audit-logs', 'bi-shield-check', 'Audit Logs'], ['/admin/backups', 'bi-cloud-arrow-down', 'Backups'], ['/admin/privacy/deletion-requests', 'bi-shield-lock', 'Privacy requests'], ['/admin/settings', 'bi-sliders', 'Cafeteria settings'], ['/notifications', 'bi-bell', 'Notifications'], ['/settings', 'bi-person-circle', 'My settings'],
    ],
    'cashier' => [
        ['/cashier/dashboard', 'bi-grid-1x2', 'Dashboard'], ['/cashier/pos', 'bi-calculator', 'Point of Sale'], ['/cashier/orders', 'bi-receipt', 'Orders'], ['/queue-board', 'bi-display', 'Queue display'], ['/cashier/inventory', 'bi-box-seam', 'Inventory'], ['/cashier/cash-count', 'bi-cash-coin', 'Cash count'], ['/notifications', 'bi-bell', 'Notifications'], ['/settings', 'bi-person-circle', 'My settings'],
    ],
    'customer' => [
        ['/customer/dashboard', 'bi-house', 'Dashboard'], ['/customer/menu', 'bi-cup-straw', 'Menu'], ['/customer/cart', 'bi-basket', 'Cart'], ['/customer/orders', 'bi-bag-check', 'My Orders'], ['/customer/reviews', 'bi-star', 'Reviews'], ['/notifications', 'bi-bell', 'Notifications'], ['/settings', 'bi-person-circle', 'My settings'],
    ],
    'rider' => [
        ['/rider/dashboard', 'bi-grid-1x2', 'Dashboard'], ['/rider/deliveries', 'bi-geo-alt', 'Deliveries'], ['/notifications', 'bi-bell', 'Notifications'], ['/settings', 'bi-person-circle', 'My settings'],
    ],
];
$items = $menus[$role] ?? [];
$nav = static function (array $items, string $path): string {
    $html = '';
    $currentPath = '/' . trim($path, '/');
    $activeHref = null;
    // Prefer the most specific matching menu, respecting route segment boundaries.
    foreach ($items as [$href]) {
        if (($currentPath === $href || str_starts_with($currentPath, $href . '/'))
            && ($activeHref === null || strlen($href) > strlen($activeHref))) {
            $activeHref = $href;
        }
    }
    foreach ($items as [$href, $icon, $label]) {
        $active = $href === $activeHref ? ' active' : '';
        $badge = $label === 'Orders' && in_array((session()->get('user')['role'] ?? null), ['admin', 'cashier'], true) ? '<span class="badge text-bg-warning ms-auto" data-pending-orders hidden>0</span>' : '';
        $html .= '<a class="nav-link' . $active . '" href="' . base_url(ltrim($href, '/')) . '"><span class="sidebar-nav-icon"><i class="bi ' . esc($icon, 'attr') . '" aria-hidden="true"></i></span><span>' . esc($label) . '</span>' . $badge . '</a>';
    }
    return $html;
};
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="cafeteria-logo-url" content="<?= esc(base_url('assets/img/jrmsu-cafeteria-logo.webp'), 'attr') ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-name" content="<?= csrf_token() ?>">
    <meta name="csrf-hash" content="<?= csrf_hash() ?>">
    <meta name="app-base-url" content="<?= esc(base_url(), 'attr') ?>">
    <title><?= esc($title ?? 'Dashboard') ?> · <?= esc($cafeteriaName ?? 'JRMSU-TC Cafeteria') ?></title>
    <link rel="icon" type="image/x-icon" href="<?= base_url('favicon.ico') ?>?v=2">
    <link href="<?= base_url('assets/vendor/bootstrap/bootstrap.min.css') ?>" rel="stylesheet">
    <link href="<?= base_url('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') ?>" rel="stylesheet">
    <link href="<?= base_url('assets/css/app.css') . '?v=20261124-corrections' ?>" rel="stylesheet">
    <?= $this->renderSection('styles') ?>
</head>
<?php $cartOwnerId = (int) ($currentUser['id'] ?? 0); ?>
<body data-sidebar-role="<?= esc($role, 'attr') ?>" data-cart-key="<?= esc(($role === 'cashier' ? 'jrmsu-pos-cart-' : 'jrmsu-cafeteria-cart-') . $cartOwnerId, 'attr') ?>">
<aside class="app-sidebar p-3 d-none d-lg-flex flex-column" data-persistent-sidebar>
    <a class="d-flex align-items-center gap-3 text-white text-decoration-none p-2 mb-4" href="<?= base_url(role_home($role)) ?>">
        <img class="brand-logo" src="<?= base_url('assets/img/jrmsu-cafeteria-logo.webp') ?>" alt="Logo">
        <div><div class="fw-bold">JRMSU-TC</div><small class="text-white-50">Cafeteria</small></div>
    </a>
    <nav class="nav flex-column gap-1" aria-label="Sidebar navigation"><?= $nav($items, $path) ?></nav>
    <div class="mt-auto pt-4 border-top border-secondary-subtle">
        <div class="d-flex align-items-center gap-3 px-2 mb-3">
            <img class="sidebar-user-avatar" src="<?= esc(user_avatar_url($user['avatar'] ?? null), 'attr') ?>" alt="<?= esc($user['name'] ?? 'User', 'attr') ?> avatar">
            <div class="min-w-0"><div class="fw-semibold text-truncate"><?= esc($user['name'] ?? 'User') ?></div><small class="text-white-50 text-capitalize"><?= esc($role) ?></small></div>
        </div>
        <form action="<?= base_url('logout') ?>" method="post" data-confirm="Sign out of your account?" data-confirm-title="Sign out" data-confirm-label="Sign out" data-confirm-class="btn-danger"><?= csrf_field() ?><button class="btn btn-outline-light w-100" type="submit"><i class="bi bi-box-arrow-right me-2"></i>Sign out</button></form>
    </div>
</aside>
<div class="offcanvas offcanvas-start" tabindex="-1" id="mobileSidebar" aria-labelledby="mobileSidebarLabel">
    <div class="offcanvas-header border-bottom border-secondary"><div class="d-flex align-items-center gap-2"><img class="brand-logo" src="<?= base_url('assets/img/jrmsu-cafeteria-logo.webp') ?>" alt="Logo"><h5 class="offcanvas-title" id="mobileSidebarLabel">JRMSU-TC Cafeteria</h5></div><button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Close"></button></div>
    <div class="offcanvas-body d-flex flex-column" data-mobile-sidebar-scroll>
        <nav aria-label="Mobile navigation" class="app-sidebar position-static d-flex flex-column p-0 w-100"><?= $nav($items, $path) ?></nav>
        <div class="d-flex align-items-center gap-3 mt-auto pt-4 mb-3 border-top border-secondary-subtle">
            <img class="sidebar-user-avatar" src="<?= esc(user_avatar_url($user['avatar'] ?? null), 'attr') ?>" alt="<?= esc($user['name'] ?? 'User', 'attr') ?> avatar">
            <div class="min-w-0"><div class="fw-semibold text-truncate"><?= esc($user['name'] ?? 'User') ?></div><small class="text-white-50 text-capitalize"><?= esc($role) ?></small></div>
        </div>
        <form action="<?= base_url('logout') ?>" method="post" data-confirm="Sign out of your account?" data-confirm-title="Sign out" data-confirm-label="Sign out" data-confirm-class="btn-danger"><?= csrf_field() ?><button class="btn btn-outline-light w-100" type="submit"><i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i>Sign out</button></form>
    </div>
</div>
<main class="app-main">
    <div class="app-topbar desktop-topbar px-4 align-items-center justify-content-between">
        <div class="topbar-heading">
            <div class="small text-secondary text-uppercase fw-semibold"><?= esc($role) ?> workspace</div>
            <div class="fw-bold"><?= esc($title ?? 'Dashboard') ?></div>
        </div>
        <div class="topbar-actions">
            <div class="dropdown">
                <button class="topbar-icon-button position-relative" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notifications" data-notification-bell>
                    <i class="bi bi-bell" aria-hidden="true"></i><span class="cart-count-badge" data-notification-count hidden>0</span>
                </button>
                <div class="dropdown-menu dropdown-menu-end p-0 shadow notification-dropdown" style="width:min(360px,90vw)">
                    <div class="d-flex align-items-center justify-content-between p-3 border-bottom"><strong>Notifications</strong><button class="btn btn-sm btn-link" type="button" data-notifications-read-all><i class="bi bi-check2-all me-1" aria-hidden="true"></i>Mark all read</button></div>
                    <div data-notification-list><div class="p-3 text-secondary small">Loading notifications…</div></div>
                    <a class="dropdown-item text-center border-top py-2" href="<?= base_url('notifications') ?>"><i class="bi bi-bell me-2" aria-hidden="true"></i>View all notifications</a>
                </div>
            </div>
            <?php if ($role === 'customer'): ?>
                <div class="cart-hover-preview">
                    <a
                        class="topbar-icon-button position-relative"
                        href="<?= base_url('customer/cart') ?>"
                        aria-label="Open cart"
                        aria-controls="desktopCartPreview"
                        aria-expanded="false"
                        data-cart-preview-trigger
                    >
                        <i class="bi bi-basket2" aria-hidden="true"></i>
                        <span class="cart-count-badge" data-cart-count hidden>0</span>
                    </a>
                    <section class="cart-preview-panel" id="desktopCartPreview" aria-label="Cart preview" data-cart-preview>
                        <div class="cart-preview-header">
                            <div>
                                <div class="cart-preview-eyebrow">Your order</div>
                                <h2 class="cart-preview-title">Cart preview</h2>
                            </div>
                            <span class="cart-preview-count" data-cart-preview-count>0 items</span>
                        </div>
                        <div class="cart-preview-items" data-cart-preview-items></div>
                        <div class="cart-preview-footer">
                            <div class="cart-preview-subtotal">
                                <span>Subtotal</span>
                                <strong data-cart-preview-subtotal>₱0.00</strong>
                            </div>
                            <a class="btn btn-primary w-100" href="<?= base_url('customer/cart') ?>">
                                <i class="bi bi-bag-check" aria-hidden="true"></i>
                                <span>View cart</span>
                            </a>
                        </div>
                    </section>
                </div>
            <?php endif; ?>
            <span class="topbar-date"><i class="bi bi-calendar3" aria-hidden="true"></i><?= date('M j, Y') ?></span>
        </div>
    </div>
    <div class="app-topbar mobile-topbar px-3 align-items-center justify-content-between">
        <button class="topbar-icon-button" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileSidebar" aria-controls="mobileSidebar" aria-label="Open navigation">
            <i class="bi bi-list" aria-hidden="true"></i>
        </button>
        <div class="fw-bold text-truncate mx-3"><?= esc($title ?? 'Dashboard') ?></div>
        <div class="d-flex align-items-center gap-1">
            <a class="topbar-icon-button position-relative" href="<?= base_url('notifications') ?>" aria-label="Notifications"><i class="bi bi-bell" aria-hidden="true"></i><span class="cart-count-badge" data-notification-count hidden>0</span></a>
        <?php if ($role === 'customer'): ?>
            <a class="topbar-icon-button position-relative" href="<?= base_url('customer/cart') ?>" aria-label="Open cart">
                <i class="bi bi-basket2" aria-hidden="true"></i>
                <span class="cart-count-badge" data-cart-count hidden>0</span>
            </a>
        <?php endif; ?>
        </div>
    </div>
    <div class="page-shell<?= preg_match('#^/(admin|cashier|customer|rider)/dashboard$#', '/' . trim($path, '/')) ? ' dashboard-page dashboard-page--' . esc($role, 'attr') : '' ?>">
        <?= view('components/alerts') ?>
        <?= $this->renderSection('content') ?>
    </div>
</main>
<div class="toast-container position-fixed bottom-0 end-0 p-3" data-notification-toasts aria-live="polite" aria-atomic="true"></div>
<script src="<?= base_url('assets/vendor/bootstrap/bootstrap.bundle.min.js') ?>"></script>
<script src="<?= base_url('assets/js/image-fallback.js') ?>"></script>
<script src="<?= base_url('assets/js/queue-sound.js') ?>"></script>
<script src="<?= base_url('assets/js/app.js') . '?v=20261112-order-alert' ?>"></script>
<script src="<?= base_url('assets/js/sidebar-scroll.js') ?>"></script>
<?php if (in_array($role, ['customer', 'cashier'], true)): ?><script src="<?= base_url('assets/js/cart.js') . '?v=20261112-reorder-alert' ?>"></script><?php endif; ?>
<?= $this->renderSection('scripts') ?>
</body>
</html>
