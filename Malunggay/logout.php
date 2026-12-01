<?php
/**
 * Logout Handler
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

logout_user();
session_start();
set_flash('info', 'You have been logged out.');
redirect_to('login.php');
