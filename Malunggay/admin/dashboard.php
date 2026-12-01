<?php
/**
 * Administrator Dashboard
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role('admin');
$pdo = get_db();

$kpiCustomers = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn();
$kpiVendors   = (int) $pdo->query("SELECT COUNT(*) FROM vendors")->fetchColumn();
$kpiOrders    = (int) $pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();
$kpiPending   = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE order_status IN ('pending','confirmed','preparing','ready')")->fetchColumn();
$kpiTodaySales = (float) $pdo->query("SELECT COALESCE(SUM(total_sales), 0) FROM sales_records WHERE recorded_date = CURDATE()")->fetchColumn();
$kpiTotalSales = (float) $pdo->query("SELECT COALESCE(SUM(total_sales), 0) FROM sales_records")->fetchColumn();

// Last 7 days sales for visual bar chart
$chartStmt = $pdo->query(
    "SELECT recorded_date, COALESCE(SUM(total_sales), 0) AS day_total
     FROM sales_records
     WHERE recorded_date >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
     GROUP BY recorded_date
     ORDER BY recorded_date ASC"
);
$rawSales = [];
foreach ($chartStmt->fetchAll() as $row) {
    $rawSales[$row['recorded_date']] = (float) $row['day_total'];
}

$chartDays = [];
$maxDaySale = 100.0;
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-{$i} days"));
    $amt = $rawSales[$d] ?? 0.0;
    if ($amt > $maxDaySale) {
        $maxDaySale = $amt;
    }
    $chartDays[] = [
        'label' => date('M d', strtotime($d)),
        'amount' => $amt,
    ];
}

$recentOrders = $pdo->query(
    "SELECT o.*, c.full_name AS customer_name
     FROM orders o
     JOIN users c ON c.id = o.customer_id
     ORDER BY o.created_at DESC, o.id DESC
     LIMIT 8"
)->fetchAll();

$pageTitle = 'Admin Dashboard';
include __DIR__ . '/../includes/header.php';
?>

<div class="container portal-container">
    <div class="section-head">
        <div>
            <span class="muted small-label">Administrator Module</span>
            <h1>System Overview &amp; Analytics</h1>
        </div>
        <div class="inline-control">
            <a href="<?= e(url('admin/reports.php')) ?>" class="btn btn-primary btn-sm">📊 Sales Reports</a>
            <a href="<?= e(url('admin/orders.php')) ?>" class="btn btn-outline btn-sm">Manage Orders</a>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="kpi-grid">
        <div class="card kpi-card">
            <span class="muted small-label">Registered Customers</span>
            <div class="kpi-value"><?= $kpiCustomers ?></div>
        </div>
        <div class="card kpi-card">
            <span class="muted small-label">Mobile Vendors</span>
            <div class="kpi-value"><?= $kpiVendors ?></div>
        </div>
        <div class="card kpi-card">
            <span class="muted small-label">Active / Pending Orders</span>
            <div class="kpi-value"><?= $kpiPending ?> <span class="muted small-label">/ <?= $kpiOrders ?> total</span></div>
        </div>
        <div class="card kpi-card">
            <span class="muted small-label">Today’s Sales</span>
            <div class="kpi-value"><?= format_peso($kpiTodaySales) ?></div>
        </div>
        <div class="card kpi-card">
            <span class="muted small-label">Cumulative Revenue</span>
            <div class="kpi-value"><?= format_peso($kpiTotalSales) ?></div>
        </div>
    </div>

    <div class="dashboard-grid">
        <div class="col-main">
            <!-- 7-Day Sales Bar Chart -->
            <section class="card">
                <div class="card-header">
                    <h2>Last 7 Days Sales Trend</h2>
                    <a href="<?= e(url('admin/reports.php')) ?>" class="btn btn-sm btn-outline">Full Report</a>
                </div>
                <div class="bar-chart">
                    <?php foreach ($chartDays as $day): ?>
                        <?php $pct = $maxDaySale > 0 ? round(($day['amount'] / $maxDaySale) * 100) : 0; ?>
                        <div class="bar-col">
                            <span class="bar-amount"><?= $day['amount'] > 0 ? format_peso($day['amount']) : '₱0' ?></span>
                            <div class="bar-track">
                                <div class="bar-fill" style="height: <?= max(4, $pct) ?>%;"></div>
                            </div>
                            <span class="bar-label"><?= e($day['label']) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <!-- Recent Orders -->
            <section class="card">
                <div class="card-header">
                    <h2>Recent Community Orders</h2>
                    <a href="<?= e(url('admin/orders.php')) ?>" class="btn btn-sm btn-outline">View All</a>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Order Code</th>
                                <th>Customer</th>
                                <th>Type</th>
                                <th>Total</th>
                                <th>Status</th>
                                <th>Placed</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentOrders as $ord): ?>
                                <tr>
                                    <td><strong><?= e($ord['order_code']) ?></strong></td>
                                    <td><?= e($ord['customer_name']) ?></td>
                                    <td><span class="badge <?= status_badge_class($ord['fulfillment_type']) ?>"><?= e(status_label($ord['fulfillment_type'])) ?></span></td>
                                    <td><?= format_peso($ord['total_amount']) ?></td>
                                    <td><span class="badge <?= status_badge_class($ord['order_status']) ?>"><?= e(status_label($ord['order_status'])) ?></span></td>
                                    <td class="muted"><?= e(time_ago($ord['created_at'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <div class="col-side">
            <!-- Live Vendor GPS Monitor -->
            <section class="card">
                <div class="card-header">
                    <h3>Live Vendor GPS</h3>
                    <span class="badge badge-green" id="vendorStatusBadge">Tracking</span>
                </div>
                <div class="muted small-text" style="margin-bottom:8px;">
                    Stop: <strong id="vendorLocationLabel">Loading...</strong> <span id="vendorLocationTime"></span>
                </div>
                <div id="adminMap" class="map-box map-box-sm" data-vendor-id="1"></div>
            </section>

            <section class="card">
                <h3>Quick Admin Shortcuts</h3>
                <div class="form-stack">
                    <a href="<?= e(url('admin/users.php')) ?>" class="btn btn-outline btn-block">👥 Manage Users &amp; Vendors</a>
                    <a href="<?= e(url('admin/products.php')) ?>" class="btn btn-outline btn-block">🥖 Manage Pandesal Products</a>
                    <a href="<?= e(url('admin/announcements.php')) ?>" class="btn btn-outline btn-block">🔊 Manage Audio Announcements</a>
                    <a href="<?= e(url('admin/reports.php?export=csv')) ?>" class="btn btn-primary btn-block">⬇ Export Sales CSV</a>
                </div>
            </section>
        </div>
    </div>
</div>

<script>
window.PAGE_INIT = { type: 'admin_dashboard', vendorId: 1 };
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
