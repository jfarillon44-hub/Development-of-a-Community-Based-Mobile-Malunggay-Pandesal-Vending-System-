<?php
/**
 * GPS Location & Vendor Status API
 * GET  -> Fetch latest vendor location, route trail & vendor status
 * POST -> Vendor/Admin updates GPS coordinates or sharing status
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$pdo = get_db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $vendorId = isset($_GET['vendor_id']) ? (int) $_GET['vendor_id'] : 1;

    $vStmt = $pdo->prepare(
        'SELECT v.*, u.full_name AS vendor_name, u.phone AS vendor_phone
         FROM vendors v
         JOIN users u ON u.id = v.user_id
         WHERE v.id = ? LIMIT 1'
    );
    $vStmt->execute([$vendorId]);
    $vendor = $vStmt->fetch();

    if (!$vendor) {
        json_response(['success' => false, 'message' => 'Vendor not found.'], 404);
    }

    $tStmt = $pdo->prepare(
        'SELECT id, latitude, longitude, location_label, accuracy_m, status_note, recorded_at
         FROM vendor_location_updates
         WHERE vendor_id = ?
         ORDER BY recorded_at DESC, id DESC
         LIMIT 12'
    );
    $tStmt->execute([$vendorId]);
    $trail = $tStmt->fetchAll();

    $latest = $trail[0] ?? null;
    if ($latest) {
        $latest['time_ago'] = time_ago($latest['recorded_at']);
    }

    json_response([
        'success' => true,
        'vendor'  => $vendor,
        'latest'  => $latest,
        'trail'   => array_reverse($trail),
    ]);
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

    if ($vendorId <= 0) {
        json_response(['success' => false, 'message' => 'Vendor profile not found.'], 404);
    }

    // Optional status / sharing update
    $allowedStatuses = ['offline', 'active', 'on_route', 'sold_out'];
    if (isset($input['current_status']) && in_array($input['current_status'], $allowedStatuses, true)) {
        $stmt = $pdo->prepare('UPDATE vendors SET current_status = ? WHERE id = ?');
        $stmt->execute([$input['current_status'], $vendorId]);
    }

    if (isset($input['is_sharing_location'])) {
        $sharing = (int) (bool) $input['is_sharing_location'];
        $stmt = $pdo->prepare('UPDATE vendors SET is_sharing_location = ? WHERE id = ?');
        $stmt->execute([$sharing, $vendorId]);
    }

    if (isset($input['latitude'], $input['longitude']) && $input['latitude'] !== '' && $input['longitude'] !== '') {
        $lat = (float) $input['latitude'];
        $lng = (float) $input['longitude'];
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            json_response(['success' => false, 'message' => 'Invalid GPS coordinates.'], 422);
        }

        $label = trim((string) ($input['location_label'] ?? 'Mobile Route Position'));
        $note  = trim((string) ($input['status_note'] ?? ''));
        $acc   = isset($input['accuracy_m']) && $input['accuracy_m'] !== '' ? (float) $input['accuracy_m'] : null;

        $ins = $pdo->prepare(
            'INSERT INTO vendor_location_updates (vendor_id, latitude, longitude, location_label, accuracy_m, status_note)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([$vendorId, $lat, $lng, $label, $acc, $note !== '' ? $note : null]);

        // Ensure sharing flag is enabled when coordinates are pushed
        $pdo->prepare('UPDATE vendors SET is_sharing_location = 1 WHERE id = ?')->execute([$vendorId]);
    }

    json_response(['success' => true, 'message' => 'Location and status updated.']);
}

json_response(['success' => false, 'message' => 'Method not allowed.'], 405);
