<?php
/**
 * Admin - User & Vendor Management
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$admin = require_role('admin');
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('error', 'Invalid CSRF token.');
        redirect_to('admin/users.php');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'create_user') {
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $email    = trim((string) ($_POST['email'] ?? ''));
        $phone    = trim((string) ($_POST['phone'] ?? ''));
        $barangay = trim((string) ($_POST['barangay'] ?? 'Barangay Poblacion'));
        $address  = trim((string) ($_POST['address'] ?? ''));
        $role     = (string) ($_POST['role'] ?? 'customer');
        $password = (string) ($_POST['password'] ?? 'password123');

        if (!in_array($role, ['customer', 'vendor', 'admin'], true)) {
            $role = 'customer';
        }

        if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            set_flash('error', 'Valid full name and email are required.');
        } else {
            $chk = $pdo->prepare('SELECT id FROM users WHERE email = ?');
            $chk->execute([$email]);
            if ($chk->fetch()) {
                set_flash('error', 'Email is already registered.');
            } else {
                $pdo->beginTransaction();
                try {
                    $ins = $pdo->prepare(
                        'INSERT INTO users (full_name, email, phone, address, barangay, role, password_hash, status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, "active")'
                    );
                    $ins->execute([$fullName, $email, $phone, $address, $barangay, $role, password_hash($password, PASSWORD_BCRYPT)]);
                    $uid = (int) $pdo->lastInsertId();

                    if ($role === 'vendor') {
                        $biz = trim((string) ($_POST['business_name'] ?? $fullName . ' Pandesal Cart'));
                        $pdo->prepare(
                            'INSERT INTO vendors (user_id, business_name, vehicle_info, route_schedule, current_status, is_sharing_location)
                             VALUES (?, ?, "Mobile Bakery Cart", "Daily Morning & Afternoon", "active", 1)'
                        )->execute([$uid, $biz]);
                    }
                    $pdo->commit();
                    set_flash('success', "Created {$role} account for {$fullName}.");
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    set_flash('error', 'Failed to create user.');
                }
            }
        }
        redirect_to('admin/users.php');
    }

    if ($action === 'toggle_status') {
        $uid = (int) ($_POST['user_id'] ?? 0);
        if ($uid === (int) $admin['id']) {
            set_flash('warning', 'You cannot deactivate your own admin account.');
        } else {
            $pdo->prepare("UPDATE users SET status = IF(status='active','inactive','active') WHERE id = ?")->execute([$uid]);
            set_flash('success', 'User status updated.');
        }
        redirect_to('admin/users.php');
    }
}

$roleFilter = $_GET['role'] ?? 'all';
$where = '';
$params = [];
if (in_array($roleFilter, ['customer', 'vendor', 'admin'], true)) {
    $where = 'WHERE u.role = ?';
    $params[] = $roleFilter;
}

$stmt = $pdo->prepare(
    "SELECT u.*, v.business_name, v.current_status AS vendor_status
     FROM users u
     LEFT JOIN vendors v ON v.user_id = u.id
     {$where}
     ORDER BY u.created_at DESC, u.id DESC"
);
$stmt->execute($params);
$users = $stmt->fetchAll();

$pageTitle = 'Manage Users';
include __DIR__ . '/../includes/header.php';
?>

<div class="container portal-container">
    <div class="section-head">
        <div>
            <span class="muted small-label">Administrator Module</span>
            <h1>Users &amp; Vendors Management</h1>
        </div>
        <div class="inline-control">
            <a href="<?= e(url('admin/users.php?role=all')) ?>" class="btn btn-sm <?= $roleFilter === 'all' ? 'btn-primary' : 'btn-outline' ?>">All</a>
            <a href="<?= e(url('admin/users.php?role=customer')) ?>" class="btn btn-sm <?= $roleFilter === 'customer' ? 'btn-primary' : 'btn-outline' ?>">Customers</a>
            <a href="<?= e(url('admin/users.php?role=vendor')) ?>" class="btn btn-sm <?= $roleFilter === 'vendor' ? 'btn-primary' : 'btn-outline' ?>">Vendors</a>
            <a href="<?= e(url('admin/users.php?role=admin')) ?>" class="btn btn-sm <?= $roleFilter === 'admin' ? 'btn-primary' : 'btn-outline' ?>">Admins</a>
        </div>
    </div>

    <div class="dashboard-grid">
        <div class="col-main">
            <section class="card">
                <h2>Registered Accounts (<?= count($users) ?>)</h2>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Role</th>
                                <th>Contact &amp; Barangay</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $u): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($u['full_name']) ?></strong>
                                        <div class="muted small-label"><?= e($u['email']) ?></div>
                                        <?php if (!empty($u['business_name'])): ?>
                                            <div class="small-label">Cart: <?= e($u['business_name']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="badge badge-blue"><?= e(ucfirst($u['role'])) ?></span></td>
                                    <td>
                                        <div><?= e($u['phone'] ?: '—') ?></div>
                                        <div class="muted small-label"><?= e($u['barangay']) ?></div>
                                    </td>
                                    <td><span class="badge <?= status_badge_class($u['status']) ?>"><?= e(ucfirst($u['status'])) ?></span></td>
                                    <td>
                                        <?php if ((int) $u['id'] !== (int) $admin['id']): ?>
                                            <form method="post" style="display:inline;">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="toggle_status">
                                                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                                <button type="submit" class="btn btn-xs btn-outline">
                                                    <?= $u['status'] === 'active' ? 'Deactivate' : 'Activate' ?>
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <span class="muted small-label">Current Admin</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <div class="col-side">
            <section class="card">
                <h3>Add New User</h3>
                <form method="post" class="form-stack">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="create_user">
                    <div class="form-group">
                        <label>Full Name</label>
                        <input type="text" name="full_name" required>
                    </div>
                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" name="email" required>
                    </div>
                    <div class="form-group">
                        <label>Phone</label>
                        <input type="text" name="phone">
                    </div>
                    <div class="form-group">
                        <label>Barangay</label>
                        <input type="text" name="barangay" value="Barangay Poblacion, Trento">
                    </div>
                    <div class="form-group">
                        <label>Address</label>
                        <input type="text" name="address">
                    </div>
                    <div class="form-group">
                        <label>Role</label>
                        <select name="role">
                            <option value="customer">Customer</option>
                            <option value="vendor">Mobile Vendor</option>
                            <option value="admin">Administrator</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Business Name (If Vendor)</label>
                        <input type="text" name="business_name" placeholder="Optional">
                    </div>
                    <div class="form-group">
                        <label>Initial Password</label>
                        <input type="password" name="password" value="password123" required minlength="6">
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Create Account</button>
                </form>
            </section>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
