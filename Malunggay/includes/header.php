<?php
/**
 * Shared HTML Header & Navigation Bar
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$user = current_user();
$pageTitle = $pageTitle ?? APP_TITLE;
$currentScript = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | <?= e(APP_TITLE) ?></title>
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="app-base" content="<?= e(app_base_url()) ?>">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body data-role="<?= e($user['role'] ?? 'guest') ?>">
<header class="site-header">
    <div class="container header-inner">
        <a href="<?= e(url('index.php')) ?>" class="brand">
            <span class="brand-logo" aria-hidden="true">🥖</span>
            <div class="brand-text">
                <span class="brand-name">Malunggay Pandesal</span>
                <span class="brand-tagline">“<?= e(APP_TAGLINE) ?>”</span>
            </div>
        </a>

        <button class="nav-toggle" id="navToggle" type="button" aria-label="Toggle Menu">☰</button>

        <nav class="main-nav" id="mainNav">
            <a href="<?= e(url('index.php')) ?>" class="<?= str_ends_with($currentScript, '/index.php') ? 'active' : '' ?>">Home &amp; Tracker</a>

            <?php if (!$user): ?>
                <a href="<?= e(url('login.php')) ?>" class="<?= str_ends_with($currentScript, '/login.php') ? 'active' : '' ?>">Login</a>
                <a href="<?= e(url('register.php')) ?>" class="btn btn-primary btn-sm">Register</a>
            <?php elseif ($user['role'] === 'customer'): ?>
                <a href="<?= e(url('customer/dashboard.php')) ?>" class="<?= str_contains($currentScript, '/customer/') ? 'active' : '' ?>">Order &amp; Track</a>
                <span class="nav-user">Hi, <?= e($user['full_name']) ?></span>
                <a href="<?= e(url('logout.php')) ?>" class="btn btn-outline btn-sm">Logout</a>
            <?php elseif ($user['role'] === 'vendor'): ?>
                <a href="<?= e(url('vendor/dashboard.php')) ?>" class="<?= str_contains($currentScript, '/vendor/') ? 'active' : '' ?>">Vendor Console</a>
                <span class="nav-user">Vendor: <?= e($user['full_name']) ?></span>
                <a href="<?= e(url('logout.php')) ?>" class="btn btn-outline btn-sm">Logout</a>
            <?php elseif ($user['role'] === 'admin'): ?>
                <a href="<?= e(url('admin/dashboard.php')) ?>" class="<?= str_ends_with($currentScript, '/admin/dashboard.php') ? 'active' : '' ?>">Dashboard</a>
                <a href="<?= e(url('admin/users.php')) ?>" class="<?= str_ends_with($currentScript, '/admin/users.php') ? 'active' : '' ?>">Users</a>
                <a href="<?= e(url('admin/products.php')) ?>" class="<?= str_ends_with($currentScript, '/admin/products.php') ? 'active' : '' ?>">Products</a>
                <a href="<?= e(url('admin/orders.php')) ?>" class="<?= str_ends_with($currentScript, '/admin/orders.php') ? 'active' : '' ?>">Orders</a>
                <a href="<?= e(url('admin/announcements.php')) ?>" class="<?= str_ends_with($currentScript, '/admin/announcements.php') ? 'active' : '' ?>">Audio Alerts</a>
                <a href="<?= e(url('admin/reports.php')) ?>" class="<?= str_ends_with($currentScript, '/admin/reports.php') ? 'active' : '' ?>">Reports</a>
                <a href="<?= e(url('logout.php')) ?>" class="btn btn-outline btn-sm">Logout</a>
            <?php endif; ?>
        </nav>
    </div>
</header>

<main class="main-content">
    <?php if ($flash): ?>
        <div class="container">
            <div class="alert alert-<?= e($flash['type']) ?>">
                <?= e($flash['message']) ?>
            </div>
        </div>
    <?php endif; ?>
