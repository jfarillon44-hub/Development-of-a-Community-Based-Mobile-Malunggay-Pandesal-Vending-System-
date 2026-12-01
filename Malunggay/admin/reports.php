<?php
/**
 * Admin - Sales Records & Reports (with CSV Export & Print View)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

require_role('admin');
$pdo = get_db();

$from = $_GET['from'] ?? date('Y-m-01');
$to   = $_GET['to'] ?? date('Y-m-d');

$stmt = $pdo->prepare(
    'SELECT sr.*, o.order_code, o.fulfillment_type, o.payment_method, c.full_name AS customer_name, v.business_name
     FROM sales_records sr
     JOIN orders o ON o.id = sr.order_id
     JOIN users c ON c.id = o.customer_id
     JOIN vendors v ON v.id = sr.vendor_id
     WHERE sr.recorded_date BETWEEN ? AND ?
     ORDER BY sr.recorded_date DESC, sr.id DESC'
);
$stmt->execute([$from, $to]);
$records = $stmt->fetchAll();

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="malunggay_sales_' . $from . '_to_' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date', 'Order Code', 'Customer', 'Vendor', 'Fulfillment', 'Payment Method', 'Items Sold', 'Total Sales (PHP)']);
    foreach ($records as $r) {
        fputcsv($out, [
            $r['recorded_date'],
            $r['order_code'],
            $r['customer_name'],
            $r['business_name'],
            $r['fulfillment_type'],
            $r['payment_method'],
            $r['items_sold'],
            number_format((float) $r['total_sales'], 2, '.', ''),
        ]);
    }
    fclose($out);
    exit;
}

$totalRevenue = 0.0;
$totalItems = 0;
foreach ($records as $r) {
    $totalRevenue += (float) $r['total_sales'];
    $totalItems += (int) $r['items_sold'];
}

$prodSummaryStmt = $pdo->prepare(
    'SELECT p.name, SUM(od.quantity) AS qty_sold, SUM(od.subtotal) AS revenue
     FROM order_details od
     JOIN orders o ON o.id = od.order_id
     JOIN products p ON p.id = od.product_id
     JOIN sales_records sr ON sr.order_id = o.id
     WHERE sr.recorded_date BETWEEN ? AND ?
     GROUP BY p.id, p.name
     ORDER BY revenue DESC'
);
$prodSummaryStmt->execute([$from, $to]);
$productSummary = $prodSummaryStmt->fetchAll();

$pageTitle = 'Sales Reports';
include __DIR__ . '/../includes/header.php';
?>

<div class="container portal-container">
    <div class="section-head">
        <div>
            <span class="muted small-label">Administrator Module</span>
            <h1>Sales Records &amp; Reports</h1>
        </div>
        <div class="no-print inline-control">
            <form method="get" class="inline-control">
                <input type="date" name="from" value="<?= e($from) ?>">
                <span>to</span>
                <input type="date" name="to" value="<?= e($to) ?>">
                <button type="submit" class="btn btn-primary btn-sm">Apply</button>
            </form>
            <a href="<?= e(url('admin/reports.php?from=' . urlencode($from) . '&to=' . urlencode($to) . '&export=csv')) ?>" class="btn btn-outline btn-sm">⬇ Export CSV</a>
            <button type="button" onclick="window.print()" class="btn btn-accent btn-sm">🖨 Print</button>
        </div>
    </div>

    <div class="kpi-grid">
        <div class="card kpi-card">
            <span class="muted small-label">Completed Orders (Period)</span>
            <div class="kpi-value"><?= count($records) ?></div>
        </div>
        <div class="card kpi-card">
            <span class="muted small-label">Total Items Sold</span>
            <div class="kpi-value"><?= $totalItems ?></div>
        </div>
        <div class="card kpi-card">
            <span class="muted small-label">Total Sales Revenue</span>
            <div class="kpi-value"><?= format_peso($totalRevenue) ?></div>
        </div>
    </div>

    <div class="dashboard-grid">
        <div class="col-main">
            <section class="card">
                <h2>Itemized Sales Transactions</h2>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Order Code</th>
                                <th>Customer</th>
                                <th>Fulfillment</th>
                                <th>Items</th>
                                <th>Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$records): ?>
                                <tr><td colspan="6" class="muted">No completed sales records found for this date range.</td></tr>
                            <?php else: ?>
                                <?php foreach ($records as $r): ?>
                                    <tr>
                                        <td><?= e($r['recorded_date']) ?></td>
                                        <td><strong><?= e($r['order_code']) ?></strong></td>
                                        <td><?= e($r['customer_name']) ?></td>
                                        <td><?= e(status_label($r['fulfillment_type'])) ?></td>
                                        <td><?= (int) $r['items_sold'] ?></td>
                                        <td><strong><?= format_peso($r['total_sales']) ?></strong></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <div class="col-side">
            <section class="card">
                <h3>Sales by Product</h3>
                <?php if (!$productSummary): ?>
                    <p class="muted">No product breakdown available.</p>
                <?php else: ?>
                    <table class="data-table">
                        <thead>
                            <tr><th>Product</th><th>Qty</th><th>Revenue</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($productSummary as $ps): ?>
                                <tr>
                                    <td><?= e($ps['name']) ?></td>
                                    <td><?= (int) $ps['qty_sold'] ?></td>
                                    <td><strong><?= format_peso($ps['revenue']) ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
