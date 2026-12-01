<?php
/**
 * Customer Module Dashboard
 * GPS Tracking, Online Ordering, Order Monitoring & Audio Announcements
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role('customer');
$pdo = get_db();

$vendor = $pdo->query(
    'SELECT v.*, u.full_name AS vendor_name, u.phone AS vendor_phone
     FROM vendors v JOIN users u ON u.id = v.user_id ORDER BY v.id ASC LIMIT 1'
)->fetch();
$vendorId = (int) ($vendor['id'] ?? 1);

$prodStmt = $pdo->prepare(
    'SELECT p.*, COALESCE(pi.available_qty, 0) AS available_qty, COALESCE(pi.is_available, 0) AS is_available
     FROM products p
     LEFT JOIN product_inventory pi ON pi.product_id = p.id AND pi.vendor_id = ?
     WHERE p.is_active = 1
     ORDER BY p.id ASC'
);
$prodStmt->execute([$vendorId]);
$products = $prodStmt->fetchAll();

$pageTitle = 'Customer Portal';
include __DIR__ . '/../includes/header.php';
?>

<div class="container portal-container">
    <!-- Top Audio Announcement & Status Banner -->
    <div class="card audio-banner">
        <div class="audio-banner-left">
            <span class="pulse-dot"></span>
            <div>
                <strong>Live Audio Announcements</strong>
                <div class="muted small-label" id="latestAnnouncementText">
                    Click “Enable Audio Alerts” to automatically hear vendor arrival and stock updates.
                </div>
            </div>
        </div>
        <div class="audio-banner-actions">
            <button type="button" class="btn btn-accent btn-sm" id="enableAudioBtn">🔊 Enable Audio Alerts</button>
            <button type="button" class="btn btn-outline btn-sm" id="testAudioBtn">Test Sound</button>
        </div>
    </div>

    <div class="dashboard-grid">
        <!-- Left Column: GPS Map + Menu + Cart -->
        <div class="col-main">
            <!-- GPS Tracking Module -->
            <section class="card">
                <div class="card-header">
                    <div>
                        <span class="muted small-label">GPS &amp; Map Module</span>
                        <h2>Mobile Vendor Location</h2>
                    </div>
                    <div class="header-badges">
                        <span class="badge <?= status_badge_class($vendor['current_status'] ?? 'offline') ?>" id="vendorStatusBadge">
                            <?= e(status_label($vendor['current_status'] ?? 'offline')) ?>
                        </span>
                        <button type="button" class="btn btn-sm btn-outline" id="locateCustomerBtn">📍 My Distance</button>
                    </div>
                </div>

                <div class="location-summary">
                    <div><strong>Vendor:</strong> <?= e($vendor['business_name'] ?? 'Mobile Vendor') ?> (<?= e($vendor['vendor_phone'] ?? '') ?>)</div>
                    <div><strong>Reported Spot:</strong> <span id="vendorLocationLabel">Loading...</span> <span class="muted" id="vendorLocationTime"></span></div>
                    <div id="customerDistanceText" class="distance-pill" style="display:none;"></div>
                </div>

                <div id="customerMap" class="map-box" data-vendor-id="<?= $vendorId ?>"></div>
            </section>

            <!-- Malunggay Pandesal Menu -->
            <section class="card">
                <div class="card-header">
                    <div>
                        <span class="muted small-label">Fresh Batch Inventory</span>
                        <h2>Malunggay Pandesal Menu</h2>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline" id="refreshMenuBtn">↻ Refresh Stock</button>
                </div>

                <div class="grid grid-2" id="customerProductGrid">
                    <?php foreach ($products as $prod): ?>
                        <?php $inStock = (int) $prod['is_available'] === 1 && (int) $prod['available_qty'] > 0; ?>
                        <div class="product-item-box" data-product-id="<?= (int) $prod['id'] ?>">
                            <div class="product-top">
                                <strong><?= e($prod['name']) ?></strong>
                                <span class="badge <?= $inStock ? 'badge-green' : 'badge-red' ?> stock-badge">
                                    <?= $inStock ? (int) $prod['available_qty'] . ' left' : 'Out of Stock' ?>
                                </span>
                            </div>
                            <p class="muted small-text"><?= e($prod['description']) ?></p>
                            <div class="product-buy-row">
                                <div>
                                    <span class="price"><?= format_peso($prod['unit_price']) ?></span>
                                    <span class="muted small-label"><?= e($prod['unit_label']) ?></span>
                                </div>
                                <div class="qty-controls">
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-primary add-to-cart-btn"
                                        data-id="<?= (int) $prod['id'] ?>"
                                        data-name="<?= e($prod['name']) ?>"
                                        data-price="<?= (float) $prod['unit_price'] ?>"
                                        data-max="<?= (int) $prod['available_qty'] ?>"
                                        <?= $inStock ? '' : 'disabled' ?>
                                    >
                                        + Add
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>

        <!-- Right Column: Cart / Order Form + My Orders + Announcements + Notifications -->
        <div class="col-side">
            <!-- Online Order Cart -->
            <section class="card">
                <div class="card-header">
                    <h2>Your Order Cart</h2>
                    <button type="button" class="btn btn-sm btn-outline" id="clearCartBtn">Clear</button>
                </div>

                <div id="cartItemsContainer" class="cart-list">
                    <p class="muted">No items selected yet. Add Malunggay Pandesal from the menu.</p>
                </div>

                <div class="cart-total-row">
                    <span>Total Amount:</span>
                    <strong id="cartTotalDisplay">₱0.00</strong>
                </div>

                <form id="placeOrderForm" class="form-stack">
                    <input type="hidden" name="vendor_id" value="<?= $vendorId ?>">
                    <div class="form-group">
                        <label for="fulfillment_type">Order Type</label>
                        <select id="fulfillment_type" name="fulfillment_type" required>
                            <option value="delivery">Doorstep Delivery (Pay Cash on Delivery)</option>
                            <option value="pickup">Pickup at Vendor Stop (Pay Cash on Pickup)</option>
                            <option value="reservation">Advance Reservation (Along Route)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="delivery_address">House Address / Nearest Landmark</label>
                        <input type="text" id="delivery_address" name="delivery_address" value="<?= e($user['address']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="contact_phone">Contact Number</label>
                        <input type="text" id="contact_phone" name="contact_phone" value="<?= e($user['phone']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="order_notes">Notes (Optional)</label>
                        <input type="text" id="order_notes" name="notes" placeholder="e.g. Gate with green roof, warm batch">
                    </div>
                    <button type="submit" class="btn btn-primary btn-block" id="submitOrderBtn">Submit Online Order</button>
                </form>
            </section>

            <!-- Notifications -->
            <section class="card">
                <div class="card-header">
                    <h3>Notifications <span class="badge badge-amber" id="notifUnreadBadge">0</span></h3>
                    <button type="button" class="btn btn-sm btn-outline" id="markNotifsReadBtn">Mark Read</button>
                </div>
                <div id="customerNotificationsList" class="compact-feed">
                    <p class="muted">Loading notifications...</p>
                </div>
            </section>

            <!-- Announcements Feed -->
            <section class="card">
                <div class="card-header">
                    <h3>Audio Announcements</h3>
                </div>
                <div id="customerAnnouncementsList" class="compact-feed">
                    <p class="muted">Loading announcements...</p>
                </div>
            </section>
        </div>
    </div>

    <!-- My Orders & Real-Time Status Tracker -->
    <section class="card">
        <div class="card-header">
            <div>
                <span class="muted small-label">Real-Time Tracking</span>
                <h2>My Orders &amp; Status</h2>
            </div>
            <button type="button" class="btn btn-sm btn-outline" id="refreshOrdersBtn">↻ Refresh Orders</button>
        </div>
        <div id="customerOrdersList" class="orders-stack">
            <p class="muted">Loading your orders...</p>
        </div>
    </section>
</div>

<script>
window.PAGE_INIT = { type: 'customer_dashboard', vendorId: <?= $vendorId ?> };
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
