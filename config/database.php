<?php
/**
 * Database Configuration & PDO Connection
 * Community-Based Mobile Malunggay Pandesal Vending System
 */

declare(strict_types=1);

define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'malunggay_pandesal_db');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

function get_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        http_response_code(500);
        if (str_contains($_SERVER['REQUEST_URI'] ?? '', '/api/')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'message' => 'Database connection failed. Please import database/malunggay_pandesal.sql in phpMyAdmin.',
            ]);
            exit;
        }
        die(
            '<div style="font-family:sans-serif;max-width:640px;margin:48px auto;padding:24px;border:1px solid #fca5a5;background:#fef2f2;border-radius:12px;">'
            . '<h2 style="margin-top:0;color:#991b1b;">Database Connection Error</h2>'
            . '<p>Could not connect to <strong>' . htmlspecialchars(DB_NAME) . '</strong>.</p>'
            . '<p>Please open <strong>phpMyAdmin</strong> and import <code>database/malunggay_pandesal.sql</code> first.</p>'
            . '</div>'
        );
    }

    return $pdo;
}
