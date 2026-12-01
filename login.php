<?php
/**
 * Login Page
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if ($existing = current_user()) {
    redirect_to(role_home($existing['role']));
}

$error = '';
$emailValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Security token mismatch. Please try again.';
    } else {
        $emailValue = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($emailValue === '' || $password === '') {
            $error = 'Please enter both email and password.';
        } else {
            $pdo = get_db();
            $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$emailValue]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($password, $user['password_hash'])) {
                $error = 'Invalid email or password.';
            } elseif ($user['status'] !== 'active') {
                $error = 'This account is currently inactive. Please contact the administrator.';
            } else {
                login_user($user);
                set_flash('success', 'Welcome back, ' . $user['full_name'] . '!');
                redirect_to(role_home($user['role']));
            }
        }
    }
}

$pageTitle = 'Login';
include __DIR__ . '/includes/header.php';
?>

<section class="section">
    <div class="container auth-wrapper">
        <div class="card auth-card">
            <h1>Sign In</h1>
            <p class="muted">Access your customer ordering portal, vendor console, or admin dashboard.</p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="post" action="<?= e(url('login.php')) ?>" class="form-stack">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email" value="<?= e($emailValue) ?>" required placeholder="you@example.com">
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" required placeholder="Enter password">
                </div>

                <button type="submit" class="btn btn-primary btn-block">Sign In</button>
            </form>

            <p class="auth-switch">
                Don’t have a customer account? <a href="<?= e(url('register.php')) ?>">Register here</a>
            </p>
        </div>

        <div class="card demo-card">
            <h3>Demo Accounts (Password: <code>password123</code>)</h3>
            <p class="muted">Click any role below to auto-fill credentials for testing:</p>
            <div class="demo-buttons">
                <button type="button" class="btn btn-outline btn-sm demo-fill-btn" data-email="customer@malunggay.local" data-pass="password123">
                    🛒 Customer (Ana Santos)
                </button>
                <button type="button" class="btn btn-outline btn-sm demo-fill-btn" data-email="vendor@malunggay.local" data-pass="password123">
                    🚲 Mobile Vendor (Mang Juan)
                </button>
                <button type="button" class="btn btn-outline btn-sm demo-fill-btn" data-email="admin@malunggay.local" data-pass="password123">
                    ⚙️ Administrator (Maria Clara)
                </button>
            </div>
        </div>
    </div>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
