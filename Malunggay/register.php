<?php
/**
 * Customer Registration Page
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if ($existing = current_user()) {
    redirect_to(role_home($existing['role']));
}

$error = '';
$form = [
    'full_name' => '',
    'email'     => '',
    'phone'     => '',
    'barangay'  => 'Barangay Poblacion, Trento',
    'address'   => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Security token mismatch. Please try again.';
    } else {
        $form['full_name'] = trim((string) ($_POST['full_name'] ?? ''));
        $form['email']     = trim((string) ($_POST['email'] ?? ''));
        $form['phone']     = trim((string) ($_POST['phone'] ?? ''));
        $form['barangay']  = trim((string) ($_POST['barangay'] ?? 'Barangay Poblacion'));
        $form['address']   = trim((string) ($_POST['address'] ?? ''));
        $password          = (string) ($_POST['password'] ?? '');
        $confirm           = (string) ($_POST['confirm_password'] ?? '');

        if ($form['full_name'] === '' || $form['email'] === '' || $form['phone'] === '' || $form['address'] === '') {
            $error = 'Please complete all required fields.';
        } elseif (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
            $error = 'Please provide a valid email address.';
        } elseif (strlen($password) < 6) {
            $error = 'Password must be at least 6 characters long.';
        } elseif ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            $pdo = get_db();
            $chk = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $chk->execute([$form['email']]);
            if ($chk->fetch()) {
                $error = 'An account with this email already exists.';
            } else {
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $ins = $pdo->prepare(
                    'INSERT INTO users (full_name, email, phone, address, barangay, role, password_hash, status)
                     VALUES (?, ?, ?, ?, ?, "customer", ?, "active")'
                );
                $ins->execute([
                    $form['full_name'],
                    $form['email'],
                    $form['phone'],
                    $form['address'],
                    $form['barangay'],
                    $hash,
                ]);
                $newId = (int) $pdo->lastInsertId();

                login_user(['id' => $newId]);
                set_flash('success', 'Account created! You can now track the vendor and order fresh Malunggay Pandesal.');
                redirect_to('customer/dashboard.php');
            }
        }
    }
}

$pageTitle = 'Customer Registration';
include __DIR__ . '/includes/header.php';
?>

<section class="section">
    <div class="container auth-wrapper">
        <div class="card auth-card">
            <h1>Customer Registration</h1>
            <p class="muted">Join your community platform to track our mobile vendor and order warm Malunggay Pandesal.</p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="post" action="<?= e(url('register.php')) ?>" class="form-stack">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                <div class="form-group">
                    <label for="full_name">Full Name</label>
                    <input type="text" id="full_name" name="full_name" value="<?= e($form['full_name']) ?>" required placeholder="Juan Dela Cruz">
                </div>

                <div class="grid grid-2">
                    <div class="form-group">
                        <label for="email">Email Address</label>
                        <input type="email" id="email" name="email" value="<?= e($form['email']) ?>" required placeholder="juan@example.com">
                    </div>
                    <div class="form-group">
                        <label for="phone">Mobile Number</label>
                        <input type="text" id="phone" name="phone" value="<?= e($form['phone']) ?>" required placeholder="09171234567">
                    </div>
                </div>

                <div class="grid grid-2">
                    <div class="form-group">
                        <label for="barangay">Barangay</label>
                        <input type="text" id="barangay" name="barangay" value="<?= e($form['barangay']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="address">Purok / Street / Landmark</label>
                        <input type="text" id="address" name="address" value="<?= e($form['address']) ?>" required placeholder="Purok 2, near Chapel">
                    </div>
                </div>

                <div class="grid grid-2">
                    <div class="form-group">
                        <label for="password">Password</label>
                        <input type="password" id="password" name="password" required minlength="6" placeholder="Min. 6 characters">
                    </div>
                    <div class="form-group">
                        <label for="confirm_password">Confirm Password</label>
                        <input type="password" id="confirm_password" name="confirm_password" required minlength="6">
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-block">Create Customer Account</button>
            </form>

            <p class="auth-switch">
                Already registered? <a href="<?= e(url('login.php')) ?>">Sign in here</a>
            </p>
        </div>
    </div>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
