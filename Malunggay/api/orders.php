<?php
/**
 * Online Ordering & Order Management API
 * GET  -> Fetch orders visible to current user role
 * POST -> Place a new order OR update order status
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$pdo = get_db();
$user = require_login();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $params = [];
    $where = '1=1';

    if ($user['role'] === 'customer') {
        $where = 'o.customer_id = ?';
        $params[] = (int) $user['id'];
    } elseif ($user['role'] === 'vendor') {
        $where = 'o.vendor_id = ?';
        $params[] = (int) ($user['vendor']['id'] ?? 0);
    }

    $stmt = $pdo->prepare(
        "SELECT o.*, c.full_name AS customer_name, c.barangay AS customer_barangay,
                v.business_name AS vendor_name
         FROM orders o
         JOIN users c ON c.id = o.customer_id
         JOIN vendors v ON v.id = o.vendor_id
         WHERE {$where}
         ORDER BY o.created_at DESC, o.id DESC
         LIMIT 50"
    );
    $stmt->execute($params);
    $orders = $stmt->fetchAll();

    if ($orders) {
        $orderIds = array_column($orders, 'id');
        $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
        $dStmt = $pdo->prepare(
            "SELECT od.*, p.name AS product_name, p.unit_label
             FROM order_details od
             JOIN products p ON p.id = od.product_id
             WHERE od.order_id IN ({$placeholders})"
        );
        $dStmt->execute($orderIds);
        $detailsByOrder = [];
        foreach ($dStmt->fetchAll() as $d) {
            $detailsByOrder[(int) $d['order_id']][] = $d;
        }
        foreach ($orders as &$ord) {
            $ord['items'] = $detailsByOrder[(int) $ord['id']] ?? [];
            $ord['time_ago'] = time_ago($ord['created_at']);
        }
        unset($ord);
    }

    json_response(['success' => true, 'orders' => $orders]);
}

if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input') ?: '[]', true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $csrf = $input['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!verify_csrf($csrf)) {
        json_response(['success' => false, 'message' => 'Invalid CSRF token.'], 403);
    }

    $action = $input['action'] ?? 'place';

    // ------------------------------------------------------------------
    // Action 1: Place a new online order
    // ------------------------------------------------------------------
    if ($action === 'place') {
        $items = $input['items'] ?? [];
        $vendorId = (int) ($input['vendor_id'] ?? 1);
        $fulfillment = $input['fulfillment_type'] ?? 'delivery';
        $address = trim((string) ($input['delivery_address'] ?? $user['address'] ?? ''));
        $phone = trim((string) ($input['contact_phone'] ?? $user['phone'] ?? ''));
        $notes = trim((string) ($input['notes'] ?? ''));

        if (!in_array($fulfillment, ['pickup', 'delivery', 'reservation'], true)) {
            $fulfillment = 'delivery';
        }
        $paymentMethod = $fulfillment === 'pickup' ? 'cash_on_pickup' : 'cash_on_delivery';

        if (!is_array($items) || count($items) === 0) {
            json_response(['success' => false, 'message' => 'Please add at least one product to your order.'], 422);
        }
        if ($address === '' || $phone === '') {
            json_response(['success' => false, 'message' => 'Delivery/pickup landmark and contact phone are required.'], 422);
        }

        try {
            $pdo->beginTransaction();

            $totalAmount = 0.0;
            $lineItems = [];

            $lockInv = $pdo->prepare(
                'SELECT p.id, p.name, p.unit_price, pi.available_qty, pi.is_available
                 FROM products p
                 JOIN product_inventory pi ON pi.product_id = p.id
                 WHERE p.id = ? AND pi.vendor_id = ? AND p.is_active = 1
                 FOR UPDATE'
            );

            foreach ($items as $item) {
                $pid = (int) ($item['product_id'] ?? 0);
                $qty = (int) ($item['quantity'] ?? 0);
                if ($pid <= 0 || $qty <= 0) {
                    continue;
                }

                $lockInv->execute([$pid, $vendorId]);
                $prod = $lockInv->fetch();
                if (!$prod || !(int) $prod['is_available']) {
                    throw new RuntimeException('One of the selected items is currently unavailable.');
                }
                if ((int) $prod['available_qty'] < $qty) {
                    throw new RuntimeException("Insufficient stock for {$prod['name']} (only {$prod['available_qty']} left).");
                }

                $unitPrice = (float) $prod['unit_price'];
                $subtotal = round($unitPrice * $qty, 2);
                $totalAmount += $subtotal;

                $lineItems[] = [
                    'product_id' => $pid,
                    'quantity'   => $qty,
                    'unit_price' => $unitPrice,
                    'subtotal'   => $subtotal,
                    'new_qty'    => (int) $prod['available_qty'] - $qty,
                ];
            }

            if (count($lineItems) === 0) {
                throw new RuntimeException('No valid order items provided.');
            }

            $orderCode = 'MP-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));

            $insOrder = $pdo->prepare(
                'INSERT INTO orders (order_code, customer_id, vendor_id, fulfillment_type, delivery_address, contact_phone, notes, total_amount, payment_method, payment_status, order_status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, "unpaid", "pending")'
            );
            $insOrder->execute([
                $orderCode,
                (int) $user['id'],
                $vendorId,
                $fulfillment,
                $address,
                $phone,
                $notes !== '' ? $notes : null,
                round($totalAmount, 2),
                $paymentMethod,
            ]);
            $orderId = (int) $pdo->lastInsertId();

            $insDetail = $pdo->prepare(
                'INSERT INTO order_details (order_id, product_id, quantity, unit_price, subtotal)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $updInv = $pdo->prepare(
                'UPDATE product_inventory SET available_qty = ?, is_available = ? WHERE vendor_id = ? AND product_id = ?'
            );

            foreach ($lineItems as $li) {
                $insDetail->execute([$orderId, $li['product_id'], $li['quantity'], $li['unit_price'], $li['subtotal']]);
                $updInv->execute([$li['new_qty'], $li['new_qty'] > 0 ? 1 : 0, $vendorId, $li['product_id']]);
            }

            $insPay = $pdo->prepare(
                'INSERT INTO payments (order_id, amount_paid, payment_method, payment_status)
                 VALUES (?, 0.00, ?, "unpaid")'
            );
            $insPay->execute([$orderId, $paymentMethod]);

            // Notify vendor
            $vUserStmt = $pdo->prepare('SELECT user_id FROM vendors WHERE id = ? LIMIT 1');
            $vUserStmt->execute([$vendorId]);
            $vendorUserId = (int) ($vUserStmt->fetchColumn() ?: 0);
            if ($vendorUserId > 0) {
                $notif = $pdo->prepare('INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)');
                $notif->execute([
                    $vendorUserId,
                    "New Order {$orderCode} Received",
                    "{$user['full_name']} ordered ₱" . number_format($totalAmount, 2) . " ({$fulfillment}) at {$address}.",
                ]);
            }

            $pdo->commit();
            json_response([
                'success'    => true,
                'message'    => "Order {$orderCode} submitted successfully!",
                'order_id'   => $orderId,
                'order_code' => $orderCode,
            ]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            json_response(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    // ------------------------------------------------------------------
    // Action 2: Update Order Status
    // ------------------------------------------------------------------
    if ($action === 'update_status') {
        $orderId = (int) ($input['order_id'] ?? 0);
        $newStatus = (string) ($input['order_status'] ?? '');
        $allowed = ['pending', 'confirmed', 'preparing', 'ready', 'completed', 'cancelled'];

        if ($orderId <= 0 || !in_array($newStatus, $allowed, true)) {
            json_response(['success' => false, 'message' => 'Invalid order status update.'], 422);
        }

        try {
            $pdo->beginTransaction();

            $oStmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
            $oStmt->execute([$orderId]);
            $order = $oStmt->fetch();

            if (!$order) {
                throw new RuntimeException('Order not found.');
            }

            if ($user['role'] === 'customer') {
                if ((int) $order['customer_id'] !== (int) $user['id'] || $newStatus !== 'cancelled' || $order['order_status'] !== 'pending') {
                    throw new RuntimeException('Customers may only cancel their own pending orders.');
                }
            } elseif ($user['role'] === 'vendor') {
                if ((int) $order['vendor_id'] !== (int) ($user['vendor']['id'] ?? 0)) {
                    throw new RuntimeException('Unauthorized vendor access.');
                }
            } elseif ($user['role'] !== 'admin') {
                throw new RuntimeException('Unauthorized.');
            }

            $oldStatus = $order['order_status'];
            if ($oldStatus === $newStatus) {
                $pdo->commit();
                json_response(['success' => true, 'message' => 'Order status unchanged.']);
            }

            $paymentStatus = $order['payment_status'];
            if ($newStatus === 'completed') {
                $paymentStatus = 'paid';
            }

            $upd = $pdo->prepare('UPDATE orders SET order_status = ?, payment_status = ? WHERE id = ?');
            $upd->execute([$newStatus, $paymentStatus, $orderId]);

            // Restore inventory if transitioning into cancelled from a non-cancelled status
            if ($newStatus === 'cancelled' && $oldStatus !== 'cancelled') {
                $dStmt = $pdo->prepare('SELECT product_id, quantity FROM order_details WHERE order_id = ?');
                $dStmt->execute([$orderId]);
                $restInv = $pdo->prepare(
                    'UPDATE product_inventory SET available_qty = available_qty + ?, is_available = 1 WHERE vendor_id = ? AND product_id = ?'
                );
                foreach ($dStmt->fetchAll() as $item) {
                    $restInv->execute([(int) $item['quantity'], (int) $order['vendor_id'], (int) $item['product_id']]);
                }
            }

            // Record payment and sales record when completed
            if ($newStatus === 'completed') {
                $refNo = 'CASH-' . str_pad((string) $orderId, 4, '0', STR_PAD_LEFT);
                $pdo->prepare(
                    'UPDATE payments SET amount_paid = ?, payment_status = "paid", reference_no = ?, paid_at = NOW() WHERE order_id = ?'
                )->execute([(float) $order['total_amount'], $refNo, $orderId]);

                $cntStmt = $pdo->prepare('SELECT COALESCE(SUM(quantity), 0) FROM order_details WHERE order_id = ?');
                $cntStmt->execute([$orderId]);
                $itemsSold = (int) $cntStmt->fetchColumn();

                $pdo->prepare(
                    'INSERT INTO sales_records (order_id, vendor_id, total_sales, items_sold, recorded_date)
                     VALUES (?, ?, ?, ?, CURDATE())
                     ON DUPLICATE KEY UPDATE total_sales = VALUES(total_sales), items_sold = VALUES(items_sold)'
                )->execute([$orderId, (int) $order['vendor_id'], (float) $order['total_amount'], $itemsSold]);
            }

            // Notify customer
            $notif = $pdo->prepare('INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)');
            $notif->execute([
                (int) $order['customer_id'],
                "Order {$order['order_code']} is now " . status_label($newStatus),
                "Your Malunggay Pandesal order status has been updated to " . status_label($newStatus) . '.',
            ]);

            $pdo->commit();
            json_response([
                'success' => true,
                'message' => "Order {$order['order_code']} updated to " . status_label($newStatus) . '.',
            ]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            json_response(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    json_response(['success' => false, 'message' => 'Unknown action.'], 400);
}

json_response(['success' => false, 'message' => 'Method not allowed.'], 405);
