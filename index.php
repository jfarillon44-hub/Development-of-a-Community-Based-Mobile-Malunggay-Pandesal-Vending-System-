<?php
/**
 * Public Home & Live Mobile Vendor Tracker
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$pdo = get_db();
$user = current_user();
$pageTitle = 'Home & Live Tracker';

$vendorStmt = $pdo->query(
    'SELECT v.*, u.full_name AS vendor_name, u.phone AS vendor_phone
     FROM vendors v
     JOIN users u ON u.id = v.user_id
     ORDER BY v.id ASC LIMIT 1'
);
$vendor = $vendorStmt->fetch();

$locStmt = $pdo->prepare(
    'SELECT * FROM vendor_location_updates WHERE vendor_id = ? ORDER BY recorded_at DESC, id DESC LIMIT 1'
);
$locStmt->execute([(int) ($vendor['id'] ?? 1)]);
$latestLoc = $locStmt->fetch();

$prodStmt = $pdo->prepare(
    'SELECT p.*, COALESCE(pi.available_qty, 0) AS available_qty, COALESCE(pi.is_available, 0) AS is_available
     FROM products p
     LEFT JOIN product_inventory pi ON pi.product_id = p.id AND pi.vendor_id = ?
     WHERE p.is_active = 1
     ORDER BY p.id ASC'
);
$prodStmt->execute([(int) ($vendor['id'] ?? 1)]);
$products = $prodStmt->fetchAll();

$annStmt = $pdo->query(
    'SELECT a.*, v.business_name
     FROM announcements a
     JOIN vendors v ON v.id = a.vendor_id
     WHERE a.is_active = 1
     ORDER BY a.created_at DESC, a.id DESC
     LIMIT 4'
);
$announcements = $annStmt->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<section class="hero-section">
    <div class="container hero-grid">
        <div class="hero-copy">
            <span class="pill-tag">Community Mobile Bakery</span>
            <h1>Freshly Baked Malunggay Pandesal, Tracked Live to Your Doorstep.</h1>
            <p class="hero-tagline">“<?= e(APP_TAGLINE) ?>”</p>
            <p class="hero-desc">
                Locate our mobile vendor on the map in real time, check warm batch availability, place online orders or reservations, and hear live audio arrival announcements right from your phone.
            </p>
            <div class="hero-actions">
                <?php if (!$user): ?>
                    <a href="<?= e(url('register.php')) ?>" class="btn btn-primary btn-lg">Order Now (Register)</a>
                    <a href="<?= e(url('login.php')) ?>" class="btn btn-outline btn-lg">Sign In</a>
                <?php else: ?>
                    <a href="<?= e(url(role_home($user['role']))) ?>" class="btn btn-primary btn-lg">Go to My Dashboard</a>
                <?php endif; ?>
                <button type="button" class="btn btn-accent btn-lg" id="enableAudioBtn">
                    🔊 Enable Audio Announcements
                </button>
            </div>
        </div>

        <div class="card vendor-live-card">
            <div class="card-header">
                <div>
                    <span class="muted small-label">Active Mobile Vendor</span>
                    <h2 class="card-title"><?= e($vendor['business_name'] ?? 'Mobile Vendor') ?></h2>
                </div>
                <span class="badge <?= status_badge_class($vendor['current_status'] ?? 'offline') ?>" id="vendorStatusBadge">
                    <?= e(status_label($vendor['current_status'] ?? 'offline')) ?>
                </span>
            </div>

            <div class="vendor-meta-list">
                <div><strong>Vehicle:</strong> <?= e($vendor['vehicle_info'] ?? 'E-Bike Cart') ?></div>
                <div><strong>Schedule:</strong> <?= e($vendor['route_schedule'] ?? 'Daily Morning & Afternoon') ?></div>
                <div>
                    <strong>Last Reported Stop:</strong>
                    <span id="vendorLocationLabel"><?= e($latestLoc['location_label'] ?? 'Location not shared yet') ?></span>
                    <span class="muted" id="vendorLocationTime">
                        (<?= e($latestLoc ? time_ago($latestLoc['recorded_at']) : 'N/A') ?>)
                    </span>
                </div>
                <?php if (!empty($latestLoc['status_note'])): ?>
                    <div class="status-note" id="vendorLocationNote">“<?= e($latestLoc['status_note']) ?>”</div>
                <?php endif; ?>
            </div>

            <div id="publicMap" class="map-box map-box-sm" data-vendor-id="<?= (int) ($vendor['id'] ?? 1) ?>"></div>
        </div>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="section-head">
            <div>
                <h2>Latest Audio Announcements</h2>
                <p class="muted">Click play on any update or enable live audio alerts above to hear vendor arrivals automatically.</p>
            </div>
        </div>

        <div class="grid grid-2" id="publicAnnouncementsList">
            <?php if (!$announcements): ?>
                <div class="card"><p class="muted">No announcements posted yet.</p></div>
            <?php else: ?>
                <?php foreach ($announcements as $ann): ?>
                    <article class="card announcement-card">
                        <div class="ann-top">
                            <span class="badge <?= status_badge_class($ann['announcement_type'] === 'arrival' ? 'active' : 'preparing') ?>">
                                <?= e(status_label($ann['announcement_type'])) ?>
                            </span>
                            <span class="muted small-label"><?= e(time_ago($ann['created_at'])) ?></span>
                        </div>
                        <h3><?= e($ann['title']) ?></h3>
                        <p><?= e($ann['message_text']) ?></p>
                        <div class="ann-actions">
                            <button
                                type="button"
                                class="btn btn-sm btn-outline play-ann-btn"
                                data-text="<?= e($ann['title'] . '. ' . $ann['message_text']) ?>"
                                data-audio-url="<?= e($ann['audio_file_path'] ? url($ann['audio_file_path']) : '') ?>"
                            >
                                ▶ Play Announcement
                            </button>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="section section-alt">
    <div class="container">
        <div class="section-head">
            <div>
                <h2>Today’s Malunggay Pandesal Menu</h2>
                <p class="muted">Live stock availability reported directly by the mobile vendor.</p>
            </div>
            <?php if ($user && $user['role'] === 'customer'): ?>
                <a href="<?= e(url('customer/dashboard.php')) ?>" class="btn btn-primary">Place an Order</a>
            <?php elseif (!$user): ?>
                <a href="<?= e(url('login.php')) ?>" class="btn btn-primary">Login to Order</a>
            <?php endif; ?>
        </div>

        <div class="grid grid-3">
            <?php foreach ($products as $prod): ?>
                <?php $inStock = (int) $prod['is_available'] === 1 && (int) $prod['available_qty'] > 0; ?>
                <div class="card product-card">
                    <div class="product-top">
                        <span class="badge <?= $inStock ? 'badge-green' : 'badge-red' ?>">
                            <?= $inStock ? (int) $prod['available_qty'] . ' available' : 'Sold Out' ?>
                        </span>
                        <?php if (!empty($prod['badge_text'])): ?>
                            <span class="badge badge-amber"><?= e($prod['badge_text']) ?></span>
                        <?php endif; ?>
                    </div>
                    <h3><?= e($prod['name']) ?></h3>
                    <p class="muted"><?= e($prod['description']) ?></p>
                    <div class="product-price-row">
                        <span class="price"><?= format_peso($prod['unit_price']) ?></span>
                        <span class="muted"><?= e($prod['unit_label']) ?></span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<script>
window.PAGE_INIT = { type: 'public_home', vendorId: <?= (int) ($vendor['id'] ?? 1) ?> };
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
