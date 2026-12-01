<?php
/**
 * Shared Application Helpers
 */

declare(strict_types=1);

define('APP_TITLE', 'Malunggay Pandesal Mobile Vending');
define('APP_TAGLINE', 'Init nga Pandesal, Duol sa Imong Panimalay!');

function app_base_url(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }

    $projectRoot = str_replace('\\', '/', realpath(__DIR__ . '/..') ?: '');
    $docRoot     = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');

    if ($docRoot !== '' && str_starts_with(strtolower($projectRoot), strtolower($docRoot))) {
        $rel = substr($projectRoot, strlen($docRoot));
        $base = rtrim($rel, '/');
    } else {
        $base = '';
    }
    return $base;
}

function url(string $path = ''): string
{
    $base = app_base_url();
    $clean = ltrim($path, '/');
    return ($base === '' ? '' : $base) . '/' . $clean;
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function format_peso(float|int|string $amount): string
{
    return '₱' . number_format((float) $amount, 2);
}

function status_badge_class(string $status): string
{
    return match ($status) {
        'on_route', 'active', 'ready', 'confirmed', 'paid' => 'badge-green',
        'preparing', 'pending', 'reservation', 'delivery'  => 'badge-amber',
        'completed', 'pickup'                              => 'badge-blue',
        'sold_out', 'cancelled', 'offline', 'inactive', 'unpaid' => 'badge-red',
        default                                            => 'badge-gray',
    };
}

function status_label(string $status): string
{
    return ucwords(str_replace('_', ' ', $status));
}

function json_response(array $data, int $statusCode = 200): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function redirect_to(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function time_ago(?string $datetime): string
{
    if (!$datetime) {
        return 'N/A';
    }
    $ts = strtotime($datetime);
    if ($ts === false) {
        return $datetime;
    }
    $diff = time() - $ts;
    if ($diff < 60) {
        return 'Just now';
    }
    if ($diff < 3600) {
        $mins = (int) floor($diff / 60);
        return $mins . ' min' . ($mins > 1 ? 's' : '') . ' ago';
    }
    if ($diff < 86400) {
        $hrs = (int) floor($diff / 3600);
        return $hrs . ' hr' . ($hrs > 1 ? 's' : '') . ' ago';
    }
    return date('M d, Y h:i A', $ts);
}
