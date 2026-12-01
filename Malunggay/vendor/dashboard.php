<?php
/**
 * Vendor Operations Console
 * GPS Location Sharing, Inventory Availability, Order Queue & Audio Broadcaster
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role('vendor');
$pdo = get_db();

$vendor = $user['vendor'] ?? null;
if (!$vendor) {
    set_flash('error', 'No vendor profile is linked to this account.');
    redirect_to('index.php');
}
$vendorId = (int) $vendor['id'];

$prodStmt = $pdo->prepare(
    'SELECT p.*, COALESCE(pi.available_qty, 0) AS available_qty, COALESCE(pi.is_available, 0) AS is_available
     FROM products p
     LEFT JOIN product_inventory pi ON pi.product_id = p.id AND pi.vendor_id = ?
     WHERE p.is_active = 1
     ORDER BY p.id ASC'
);
$prodStmt->execute([$vendorId]);
$products = $prodStmt->fetchAll();

$locStmt = $pdo->prepare('SELECT * FROM vendor_location_updates WHERE vendor_id = ? ORDER BY recorded_at DESC, id DESC LIMIT 1');
$locStmt->execute([$vendorId]);
$latestLoc = $locStmt->fetch();

$pageTitle = 'Vendor Console';
include __DIR__ . '/../includes/header.php';
?>

<div class="container portal-container">
    <!-- Top Vendor Summary -->
    <div class="card vendor-header-card">
        <div class="vendor-header-info">
            <span class="muted small-label">Mobile Vendor Console</span>
            <h1><?= e($vendor['business_name']) ?></h1>
            <p class="muted"><?= e($vendor['vehicle_info']) ?> &bull; <?= e($vendor['route_schedule']) ?></p>
        </div>
        <div class="vendor-status-controls">
            <label for="vendorStatusSelect" class="small-label">Operating Status</label>
            <div class="inline-control">
                <select id="vendorStatusSelect">
                    <?php foreach (['on_route' => 'On Route', 'active' => 'Active / Parked', 'sold_out' => 'Sold Out', 'offline' => 'Offline'] as $val => $lbl): ?>
                        <option value="<?= e($val) ?>" <?= $vendor['current_status'] === $val ? 'selected' : '' ?>><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="button" class="btn btn-primary btn-sm" id="saveVendorStatusBtn">Update</button>
            </div>
        </div>
    </div>

    <div class="dashboard-grid">
        <!-- Left Column: Incoming Orders + Stock Manager -->
        <div class="col-main">
            <!-- Incoming Order Queue -->
            <section class="card">
                <div class="card-header">
                    <div>
                        <span class="muted small-label">Live Order Queue</span>
                        <h2>Customer Orders</h2>
                    </div>
                    <div class="inline-control">
                        <button type="button" class="btn btn-accent btn-sm" id="enableVendorChimeBtn">🔔 Enable Order Chime</button>
                        <button type="button" class="btn btn-outline btn-sm" id="refreshVendorOrdersBtn">↻ Refresh</button>
                    </div>
                </div>

                <div class="tab-bar" id="vendorOrderTabs">
                    <button type="button" class="tab-btn active" data-filter="active">Active Queue</button>
                    <button type="button" class="tab-btn" data-filter="completed">Completed</button>
                    <button type="button" class="tab-btn" data-filter="all">All Orders</button>
                </div>

                <div id="vendorOrdersList" class="orders-stack">
                    <p class="muted">Loading incoming orders...</p>
                </div>
            </section>

            <!-- Product Availability & Inventory -->
            <section class="card">
                <div class="card-header">
                    <div>
                        <span class="muted small-label">Inventory Control</span>
                        <h2>Product Stock &amp; Availability</h2>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Price</th>
                                <th>Stock Qty</th>
                                <th>Available</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($products as $prod): ?>
                                <tr data-inventory-row="<?= (int) $prod['id'] ?>">
                                    <td>
                                        <strong><?= e($prod['name']) ?></strong>
                                        <div class="muted small-label"><?= e($prod['unit_label']) ?></div>
                                    </td>
                                    <td><?= format_peso($prod['unit_price']) ?></td>
                                    <td>
                                        <input
                                            type="number"
                                            min="0"
                                            max="9999"
                                            class="input-compact inv-qty-input"
                                            value="<?= (int) $prod['available_qty'] ?>"
                                        >
                                    </td>
                                    <td>
                                        <label class="switch-label">
                                            <input type="checkbox" class="inv-avail-check" <?= (int) $prod['is_available'] === 1 ? 'checked' : '' ?>>
                                            <span>Active</span>
                                        </label>
                                    </td>
                                    <td>
                                        <button type="button" class="btn btn-sm btn-primary save-inv-btn" data-product-id="<?= (int) $prod['id'] ?>">
                                            Save
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <!-- Right Column: GPS Sharing + Audio Broadcaster -->
        <div class="col-side">
            <!-- GPS Location Broadcaster -->
            <section class="card">
                <div class="card-header">
                    <div>
                        <span class="muted small-label">GPS &amp; Route Sharing</span>
                        <h3>Share Vendor Location</h3>
                    </div>
                    <span class="badge <?= (int) $vendor['is_sharing_location'] === 1 ? 'badge-green' : 'badge-gray' ?>" id="gpsSharingBadge">
                        <?= (int) $vendor['is_sharing_location'] === 1 ? 'Sharing On' : 'Sharing Off' ?>
                    </span>
                </div>

                <div class="gps-actions">
                    <button type="button" class="btn btn-primary btn-sm" id="toggleLiveGpsBtn">📡 Start Live Device GPS</button>
                    <button type="button" class="btn btn-outline btn-sm" id="stopGpsSharingBtn">Pause Sharing</button>
                </div>

                <p class="muted small-text">
                    Tip: Use Live Device GPS on your smartphone, or click anywhere on the map / choose a route stop preset below to update your position.
                </p>

                <div id="vendorMap" class="map-box map-box-sm" data-vendor-id="<?= $vendorId ?>"></div>

                <div class="preset-stops">
                    <span class="small-label muted">Quick Route Stop Presets (Trento, Agusan del Sur):</span>
                    <div class="preset-btn-group">
                        <button type="button" class="btn btn-xs btn-outline preset-stop-btn" data-lat="8.0408" data-lng="126.0615" data-label="Trento Bakery Hub - Poblacion">Bakery Hub</button>
                        <button type="button" class="btn btn-xs btn-outline preset-stop-btn" data-lat="8.0419" data-lng="126.0634" data-label="Trento Municipal Hall, Poblacion">Municipal Hall</button>
                        <button type="button" class="btn btn-xs btn-outline preset-stop-btn" data-lat="8.0431" data-lng="126.0648" data-label="Trento Public Market">Public Market</button>
                        <button type="button" class="btn btn-xs btn-outline preset-stop-btn" data-lat="8.0445" data-lng="126.0660" data-label="Trento Central Elementary School">Elem. School</button>
                    </div>
                </div>

                <form id="manualLocationForm" class="form-stack">
                    <div class="grid grid-2">
                        <div class="form-group">
                            <label for="gpsLat">Latitude</label>
                            <input type="number" step="0.000001" id="gpsLat" name="latitude" value="<?= e((string) ($latestLoc['latitude'] ?? '8.041900')) ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="gpsLng">Longitude</label>
                            <input type="number" step="0.000001" id="gpsLng" name="longitude" value="<?= e((string) ($latestLoc['longitude'] ?? '126.063400')) ?>" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="gpsLabel">Current Stop / Barangay Landmark</label>
                        <input type="text" id="gpsLabel" name="location_label" value="<?= e($latestLoc['location_label'] ?? 'Trento Municipal Hall, Poblacion') ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="gpsNote">Route Note (Optional)</label>
                        <input type="text" id="gpsNote" name="status_note" placeholder="e.g. Parked for 10 mins near basketball court">
                    </div>
                    <button type="submit" class="btn btn-primary btn-block btn-sm">Update Vendor Position</button>
                </form>
            </section>

            <!-- Audio Announcement Broadcaster -->
            <section class="card">
                <div class="card-header">
                    <div>
                        <span class="muted small-label">Audio Announcement Module</span>
                        <h3>Broadcast Announcement</h3>
                    </div>
                </div>

                <div class="preset-stops">
                    <span class="small-label muted">Quick Presets:</span>
                    <div class="preset-btn-group">
                        <button
                            type="button"
                            class="btn btn-xs btn-outline preset-ann-btn"
                            data-type="arrival"
                            data-title="Malunggay Pandesal Has Arrived!"
                            data-msg="Maayong adlaw! Init nga Malunggay Pandesal naa na sa inyong lugar. Duol na kamo o pag-order online!"
                        >Arrival Call</button>
                        <button
                            type="button"
                            class="btn btn-xs btn-outline preset-ann-btn"
                            data-type="stock_alert"
                            data-title="Fresh Hot Batch Ready!"
                            data-msg="Bag-ong haon nga Malunggay Classic ug Cheese Pandesal! Order now while still warm."
                        >Fresh Batch</button>
                        <button
                            type="button"
                            class="btn btn-xs btn-outline preset-ann-btn"
                            data-type="route_update"
                            data-title="Moving to Next Stop"
                            data-msg="We are now moving to our next purok stop in 5 minutes. Submit your reservation now!"
                        >Next Stop</button>
                    </div>
                </div>

                <form id="broadcastAnnForm" class="form-stack" enctype="multipart/form-data">
                    <div class="form-group">
                        <label for="annType">Announcement Type</label>
                        <select id="annType" name="announcement_type">
                            <option value="arrival">Vendor Arrival</option>
                            <option value="route_update">Route Update</option>
                            <option value="stock_alert">Stock Alert</option>
                            <option value="promo">Promo / Special</option>
                            <option value="general">General</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="annTitle">Title</label>
                        <input type="text" id="annTitle" name="title" required placeholder="e.g. Arrived at Purok 2!">
                    </div>
                    <div class="form-group">
                        <label for="annMessage">Spoken / Text Message</label>
                        <textarea id="annMessage" name="message_text" rows="3" required placeholder="Message customers will hear via Text-to-Speech or read on screen..."></textarea>
                    </div>

                    <div class="voice-recorder-box">
                        <span class="small-label">Optional Recorded Voice Clip (uses TTS if skipped):</span>
                        <div class="inline-control">
                            <button type="button" class="btn btn-sm btn-outline" id="recordVoiceBtn">🎙️ Record Voice</button>
                            <span id="recordStatusText" class="muted small-label">Ready</span>
                        </div>
                        <input type="file" id="annAudioFile" name="audio_file" accept="audio/*" class="file-input-sm">
                    </div>

                    <div class="inline-control">
                        <button type="button" class="btn btn-outline btn-sm" id="previewTtsBtn">▶ Preview Voice</button>
                        <button type="submit" class="btn btn-primary btn-sm" style="flex:1;">📢 Broadcast Now</button>
                    </div>
                </form>
            </section>
        </div>
    </div>
</div>

<script>
window.PAGE_INIT = { type: 'vendor_dashboard', vendorId: <?= $vendorId ?> };
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
