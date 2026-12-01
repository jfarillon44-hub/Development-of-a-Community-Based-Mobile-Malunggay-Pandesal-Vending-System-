<?php
/**
 * User Notifications API
 * GET  -> List user's notifications & unread count
 * POST -> Mark notifications as read
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$pdo = get_db();
$user = require_login();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $stmt = $pdo->prepare(
        'SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 20'
    );
    $stmt->execute([(int) $user['id']]);
    $list = $stmt->fetchAll();

    $unread = 0;
    foreach ($list as &$n) {
        if (!(int) $n['is_read']) {
            $unread++;
        }
        $n['time_ago'] = time_ago($n['created_at']);
    }
    unset($n);

    json_response([
        'success' => true,
        'unread_count' => $unread,
        'notifications' => $list,
    ]);
}

if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input') ?: '[]', true) ?: $_POST;
    $csrf = $input['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!verify_csrf($csrf)) {
        json_response(['success' => false, 'message' => 'Invalid CSRF token.'], 403);
    }

    $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?')->execute([(int) $user['id']]);
    json_response(['success' => true]);
}

json_response(['success' => false, 'message' => 'Method not allowed.'], 405);
