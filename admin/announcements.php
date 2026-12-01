<?php
/**
 * Admin - Audio Announcements Management
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$admin = require_role('admin');
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('error', 'Invalid CSRF token.');
        redirect_to('admin/announcements.php');
    }

    $action = $_POST['action'] ?? '';
    $annId = (int) ($_POST['announcement_id'] ?? 0);

    if ($action === 'toggle_active' && $annId > 0) {
        $pdo->prepare('UPDATE announcements SET is_active = IF(is_active=1,0,1) WHERE id = ?')->execute([$annId]);
        set_flash('success', 'Announcement visibility updated.');
    } elseif ($action === 'delete' && $annId > 0) {
        $pdo->prepare('DELETE FROM announcements WHERE id = ?')->execute([$annId]);
        set_flash('success', 'Announcement deleted.');
    } elseif ($action === 'create_admin_ann') {
        $title = trim((string) ($_POST['title'] ?? ''));
        $msg = trim((string) ($_POST['message_text'] ?? ''));
        $type = (string) ($_POST['announcement_type'] ?? 'general');
        if ($title !== '' && $msg !== '') {
            $pdo->prepare(
                'INSERT INTO announcements (vendor_id, created_by, title, message_text, announcement_type, audio_mode, is_active)
                 VALUES (1, ?, ?, ?, ?, "tts", 1)'
            )->execute([(int) $admin['id'], $title, $msg, $type]);
            set_flash('success', 'Announcement published.');
        }
    }
    redirect_to('admin/announcements.php');
}

$announcements = $pdo->query(
    'SELECT a.*, u.full_name AS author_name, v.business_name
     FROM announcements a
     JOIN users u ON u.id = a.created_by
     JOIN vendors v ON v.id = a.vendor_id
     ORDER BY a.created_at DESC, a.id DESC'
)->fetchAll();

$pageTitle = 'Manage Announcements';
include __DIR__ . '/../includes/header.php';
?>

<div class="container portal-container">
    <div class="section-head">
        <div>
            <span class="muted small-label">Administrator Module</span>
            <h1>Audio Announcements Management</h1>
        </div>
    </div>

    <div class="dashboard-grid">
        <div class="col-main">
            <section class="card">
                <h2>All Announcements (<?= count($announcements) ?>)</h2>
                <div class="orders-stack">
                    <?php foreach ($announcements as $ann): ?>
                        <div class="card announcement-card">
                            <div class="ann-top">
                                <div>
                                    <span class="badge badge-amber"><?= e(status_label($ann['announcement_type'])) ?></span>
                                    <span class="badge <?= (int) $ann['is_active'] === 1 ? 'badge-green' : 'badge-gray' ?>">
                                        <?= (int) $ann['is_active'] === 1 ? 'Active' : 'Hidden' ?>
                                    </span>
                                    <span class="badge badge-blue"><?= strtoupper(e($ann['audio_mode'])) ?></span>
                                </div>
                                <span class="muted small-label"><?= e(time_ago($ann['created_at'])) ?> by <?= e($ann['author_name']) ?></span>
                            </div>
                            <h3><?= e($ann['title']) ?></h3>
                            <p><?= e($ann['message_text']) ?></p>
                            <div class="inline-control">
                                <button
                                    type="button"
                                    class="btn btn-xs btn-outline play-ann-btn"
                                    data-text="<?= e($ann['title'] . '. ' . $ann['message_text']) ?>"
                                    data-audio-url="<?= e($ann['audio_file_path'] ? url($ann['audio_file_path']) : '') ?>"
                                >▶ Play</button>

                                <form method="post" style="display:inline;">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="toggle_active">
                                    <input type="hidden" name="announcement_id" value="<?= (int) $ann['id'] ?>">
                                    <button type="submit" class="btn btn-xs btn-outline">
                                        <?= (int) $ann['is_active'] === 1 ? 'Hide' : 'Show' ?>
                                    </button>
                                </form>

                                <form method="post" style="display:inline;" onsubmit="return confirm('Delete this announcement?');">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="announcement_id" value="<?= (int) $ann['id'] ?>">
                                    <button type="submit" class="btn btn-xs btn-danger">Delete</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>

        <div class="col-side">
            <section class="card">
                <h3>Publish System Announcement</h3>
                <form method="post" class="form-stack">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="create_admin_ann">
                    <div class="form-group">
                        <label>Type</label>
                        <select name="announcement_type">
                            <option value="general">General</option>
                            <option value="route_update">Route Update</option>
                            <option value="promo">Community Promo</option>
                            <option value="arrival">Arrival</option>
                            <option value="stock_alert">Stock Alert</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Title</label>
                        <input type="text" name="title" required>
                    </div>
                    <div class="form-group">
                        <label>Message</label>
                        <textarea name="message_text" rows="4" required></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Publish Audio Alert</button>
                </form>
            </section>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
