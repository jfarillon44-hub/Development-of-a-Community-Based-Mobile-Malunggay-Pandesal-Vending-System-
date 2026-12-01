<?php
/**
 * Audio Announcements API
 * GET  -> Fetch active announcements
 * POST -> Vendor/Admin creates a TTS or Recorded Audio announcement
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$pdo = get_db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $limit = min(30, max(1, (int) ($_GET['limit'] ?? 10)));
    $stmt = $pdo->prepare(
        "SELECT a.*, v.business_name AS vendor_name, u.full_name AS author_name
         FROM announcements a
         JOIN vendors v ON v.id = a.vendor_id
         JOIN users u ON u.id = a.created_by
         WHERE a.is_active = 1
         ORDER BY a.created_at DESC, a.id DESC
         LIMIT {$limit}"
    );
    $stmt->execute();
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['time_ago'] = time_ago($row['created_at']);
        $row['audio_url'] = $row['audio_file_path'] ? url($row['audio_file_path']) : null;
    }
    unset($row);

    json_response(['success' => true, 'announcements' => $rows]);
}

if ($method === 'POST') {
    $user = require_login();
    if (!in_array($user['role'], ['vendor', 'admin'], true)) {
        json_response(['success' => false, 'message' => 'Unauthorized.'], 403);
    }

    $isMultipart = str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/form-data');
    $input = $isMultipart ? $_POST : (json_decode(file_get_contents('php://input') ?: '[]', true) ?: $_POST);

    $csrf = $input['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!verify_csrf($csrf)) {
        json_response(['success' => false, 'message' => 'Invalid CSRF token.'], 403);
    }

    $title = trim((string) ($input['title'] ?? ''));
    $messageText = trim((string) ($input['message_text'] ?? ''));
    $type = (string) ($input['announcement_type'] ?? 'general');
    $allowedTypes = ['arrival', 'route_update', 'stock_alert', 'promo', 'general'];
    if (!in_array($type, $allowedTypes, true)) {
        $type = 'general';
    }

    if ($title === '' || $messageText === '') {
        json_response(['success' => false, 'message' => 'Announcement title and message are required.'], 422);
    }

    $vendorId = $user['role'] === 'vendor'
        ? (int) ($user['vendor']['id'] ?? 0)
        : (int) ($input['vendor_id'] ?? 1);

    $audioMode = 'tts';
    $audioPath = null;

    if (!empty($_FILES['audio_file']) && ($_FILES['audio_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        $tmpName = $_FILES['audio_file']['tmp_name'];
        $origName = $_FILES['audio_file']['name'] ?? 'voice.webm';
        $size = (int) ($_FILES['audio_file']['size'] ?? 0);

        if ($size > 5 * 1024 * 1024) {
            json_response(['success' => false, 'message' => 'Audio file must not exceed 5 MB.'], 422);
        }

        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowedExt = ['mp3', 'wav', 'ogg', 'webm', 'm4a'];
        if (!in_array($ext, $allowedExt, true)) {
            json_response(['success' => false, 'message' => 'Unsupported audio format. Use MP3, WAV, OGG, M4A, or WebM.'], 422);
        }

        $uploadDir = __DIR__ . '/../uploads/audio';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }

        $fileName = 'ann_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
        $destPath = $uploadDir . '/' . $fileName;

        if (!move_uploaded_file($tmpName, $destPath)) {
            json_response(['success' => false, 'message' => 'Failed to store uploaded audio file.'], 500);
        }

        $audioMode = 'recorded';
        $audioPath = 'uploads/audio/' . $fileName;
    }

    $ins = $pdo->prepare(
        'INSERT INTO announcements (vendor_id, created_by, title, message_text, announcement_type, audio_mode, audio_file_path, is_active)
         VALUES (?, ?, ?, ?, ?, ?, ?, 1)'
    );
    $ins->execute([$vendorId, (int) $user['id'], $title, $messageText, $type, $audioMode, $audioPath]);
    $annId = (int) $pdo->lastInsertId();

    // Broadcast notification to active customers
    $custStmt = $pdo->query("SELECT id FROM users WHERE role = 'customer' AND status = 'active'");
    $notifIns = $pdo->prepare('INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)');
    foreach ($custStmt->fetchAll() as $cust) {
        $notifIns->execute([(int) $cust['id'], "🔊 {$title}", $messageText]);
    }

    json_response([
        'success' => true,
        'message' => 'Audio announcement broadcast successfully!',
        'announcement_id' => $annId,
        'audio_mode' => $audioMode,
        'audio_url' => $audioPath ? url($audioPath) : null,
    ]);
}

json_response(['success' => false, 'message' => 'Method not allowed.'], 405);
