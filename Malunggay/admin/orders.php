<?php
/**
 * Admin - Order Monitoring & Receipt View
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

require_role('admin');
$pdo = get_db();

$receiptId = isset($_GET['receipt']) ? (int) $_GET['receipt'] : 0;
if ($receiptId > 0) {
    $rStmt = $pdo->prepare(
        'SELECT o.*, c.full_name AS customer_name, c.email AS customer_email, v.business_name
         FROM orders o
         JOIN users c ON c.id = o.customer_id
         JOIN vendors v ON v.id = o.vendor_id
         WHERE o.id = ?'
    );
    $rStmt->execute([$receiptId]);
    $receipt = $rStmt->fetch();

    if ($receipt) {
        $itemsStmt = $pdo->prepare(
            'SELECT od.*, p.name AS product_name FROM order_details od JOIN products p ON p.id = od.product_id WHERE od.order_id = ?'
        );
        $itemsStmt->execute([$receiptId]);
        $receiptItems = $itemsStmt->fetchAll();

        $pageTitle = 'Order Receipt ' . $receipt['order_code'];
        include __DIR__ . '/../includes/header.php';
        ?>
        <div class="container portal-container">
            <div class="card receipt-card">
                <div class="card-header">
                    <div>
                        <h2><?= e($receipt['business_name']) ?></h2>
                        <p class="muted">“<?= e(APP_TAGLINE) ?>”</p>
                    </div>
                    <div class="no-print inline-control">
                        <button type="button" onclick="window.print()" class="btn btn-primary btn-sm">🖨 Print Receipt</button>
                        <a href="<?= e(url('admin/orders.php')) ?>" class="btn btn-outline btn-sm">Back to Orders</a>
                    </div>
                </div>
                <hr class="divider">
                <div class="grid grid-2">
                    <div>
                        <p><strong>Order Code:</strong> <?= e($receipt['order_code']) ?></p>
                        <p><strong>Customer:</strong> <?= e($receipt['customer_name']) ?></p>
                        <p><strong>Phone:</strong> <?= e($receipt['contact_phone']) ?></p>
                    </div>
                    <div>
                        <p><strong>Date:</strong> <?= e(date('M d, Y h:i A', strtotime($receipt['created_at']))) ?></p>
                        <p><strong>Type:</strong> <?= e(status_label($receipt['fulfillment_type'])) ?></p>
                        <p><strong>Address:</strong> <?= e($receipt['delivery_address']) ?></p>
                    </div>
                </div>
                <table class="data-table" style="margin-top:16px;">
                    <thead>
                        <tr><th>Item</th><th>Qty</th><th>Unit Price</th><th>Subtotal</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($receiptItems as $ri): ?>
                            <tr>
                                <td><?= e($ri['product_name']) ?></td>
                                <td><?= (int) $ri['quantity'] ?></td>
                                <td><?= format_peso($ri['unit_price']) ?></td>
                                <td><?= format_peso($ri['subtotal']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <div class="cart-total-row" style="margin-top:16px;">
                    <span>Status: <?= e(status_label($receipt['order_status'])) ?> (<?= e(status_label($receipt['payment_status'])) ?>)</span>
                    <strong>Total: <?= format_peso($receipt['total_amount']) ?></strong>
                </div>
            </div>
        </div>
        <?php
        include __DIR__ . '/../includes/footer.php';
        exit;
    }
}

$statusFilter = $_GET['status'] ?? 'all';
$search = trim((string) ($_GET['q'] ?? ''));

$where = ['1=1'];
$params = [];
if (in_array($statusFilter, ['pending', 'confirmed', 'preparing', 'ready', 'completed', 'cancelled'], true)) {
    $where[] = 'o.order_status = ?';
    $params[] = $statusFilter;
}
if ($search !== '') {
    $where[] = '(o.order_code LIKE ? OR c.full_name LIKE ? OR o.delivery_address LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$sql = 'SELECT o.*, c.full_name AS customer_name, v.business_name
        FROM orders o
        JOIN users c ON c.id = o.customer_id
        JOIN vendors v ON v.id = o.vendor_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY o.created_at DESC, o.id DESC
        LIMIT 100';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

$pageTitle = 'Order Monitoring';
include __DIR__ . '/../includes/header.php';
?>

<div class="container portal-container">
    <div class="section-head">
        <div>
            <span class="muted small-label">Administrator Module</span>
            <h1>Community Order Monitoring</h1>
        </div>
        <form method="get" class="inline-control">
            <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search code, customer, address...">
            <select name="status">
                <option value="all">All Statuses</option>
                <?php foreach (['pending', 'confirmed', 'preparing', 'ready', 'completed', 'cancelled'] as $st): ?>
                    <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e(status_label($st)) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-primary btn-sm">Filter</button>
        </form>
    </div>

    <section class="card">
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Customer</th>
                        <th>Fulfillment &amp; Landmark</th>
                        <th>Total</th>
                        <th>Payment</th>
                        <th>Status</th>
                        <th>Update / Receipt</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$orders): ?>
                        <tr><td colspan="7" class="muted">No orders matched your filter.</td></tr>
                    <?php else: ?>
                        <?php foreach ($orders as $ord): ?>
                            <tr>
                                <td>
                                    <strong><?= e($ord['order_code']) ?></strong>
                                    <div class="muted small-label"><?= e(time_ago($ord['created_at'])) ?></div>
                                </td>
                                <td>
                                    <?= e($ord['customer_name']) ?>
                                    <div class="muted small-label"><?= e($ord['contact_phone']) ?></div>
                                </td>
                                <td>
                                    <span class="badge <?= status_badge_class($ord['fulfillment_type']) ?>"><?= e(status_label($ord['fulfillment_type'])) ?></span>
                                    <div class="small-label"><?= e($ord['delivery_address']) ?></div>
                                </td>
                                <td><strong><?= format_peso($ord['total_amount']) ?></strong></td>
                                <td><span class="badge <?= status_badge_class($ord['payment_status']) ?>"><?= e(status_label($ord['payment_status'])) ?></span></td>
                                <td><span class="badge <?= status_badge_class($ord['order_status']) ?>"><?= e(status_label($ord['order_status'])) ?></span></td>
                                <td>
                                    <div class="inline-control">
                                        <select class="admin-order-status-select" data-order-id="<?= (int) $ord['id'] ?>">
                                            <?php foreach (['pending', 'confirmed', 'preparing', 'ready', 'completed', 'cancelled'] as $st): ?>
                                                <option value="<?= e($st) ?>" <?= $ord['order_status'] === $st ? 'selected' : '' ?>><?= e(status_label($st)) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <a href="<?= e(url('admin/orders.php?receipt=' . (int) $ord['id'])) ?>" class="btn btn-xs btn-outline">Receipt</a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
