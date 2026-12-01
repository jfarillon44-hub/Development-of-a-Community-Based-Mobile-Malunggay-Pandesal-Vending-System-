<?php
/**
 * Product & Inventory Availability API
 * GET  -> List active products and current vendor stock
 * POST -> Vendor/Admin updates stock quantity or availability
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$pdo = get_db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $vendorId = isset($_GET['vendor_id']) ? (int) $_GET['vendor_id'] : 1;

    $stmt = $pdo->prepare(
        'SELECT p.id, p.name, p.description, p.unit_price, p.unit_label, p.category, p.badge_text,
                COALESCE(pi.available_qty, 0) AS available_qty,
                COALESCE(pi.is_available, 0) AS is_available,
                pi.updated_at
         FROM products p
         LEFT JOIN product_inventory pi ON pi.product_id = p.id AND pi.vendor_id = ?
         WHERE p.is_active = 1
         ORDER BY p.id ASC'
    );
    $stmt->execute([$vendorId]);
    $products = $stmt->fetchAll();

    json_response(['success' => true, 'products' => $products]);
}

if ($method === 'POST') {
    $user = require_login();
    if (!in_array($user['role'], ['vendor', 'admin'], true)) {
        json_response(['success' => false, 'message' => 'Unauthorized.'], 403);
    }

    $input = json_decode(file_get_contents('php://input') ?: '[]', true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $csrf = $input['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!verify_csrf($csrf)) {
        json_response(['success' => false, 'message' => 'Invalid CSRF token.'], 403);
    }

    $vendorId = $user['role'] === 'vendor'
        ? (int) ($user['vendor']['id'] ?? 0)
        : (int) ($input['vendor_id'] ?? 1);

    $productId = (int) ($input['product_id'] ?? 0);
    $qty = max(0, (int) ($input['available_qty'] ?? 0));
    $isAvailable = isset($input['is_available']) ? (int) (bool) $input['is_available'] : ($qty > 0 ? 1 : 0);

    if ($qty === 0) {
        $isAvailable = 0;
    }

    if ($vendorId <= 0 || $productId <= 0) {
        json_response(['success' => false, 'message' => 'Invalid product or vendor ID.'], 422);
    }

    $upsert = $pdo->prepare(
        'INSERT INTO product_inventory (vendor_id, product_id, available_qty, is_available)
         VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE available_qty = VALUES(available_qty), is_available = VALUES(is_available)'
    );
    $upsert->execute([$vendorId, $productId, $qty, $isAvailable]);

    json_response([
        'success' => true,
        'message' => 'Inventory updated successfully.',
        'available_qty' => $qty,
        'is_available' => $isAvailable,
    ]);
}

json_response(['success' => false, 'message' => 'Method not allowed.'], 405);
