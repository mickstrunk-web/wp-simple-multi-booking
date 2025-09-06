<?php
if (!defined('ABSPATH')) { exit; }

function wsmb_current_rest_route(): string {
    if (isset($_GET['rest_route'])) return (string) $_GET['rest_route'];
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    $prefix = function_exists('rest_get_url_prefix') ? rest_get_url_prefix() : 'wp-json';
    if ($uri && preg_match('#/' . preg_quote($prefix, '#') . '(/.*)$#', $uri, $m)) return $m[1];
    return '';
}
function wsmb_route_allowed(string $route): bool {
    $allow = [
        '#^/wsmb/v1/bookings/?$#',     // Sammlung GET
        '#^/wsmb/v1/bookings/\d+/?$#', // falls später Single-GET ergänzt wird
    ];
    foreach ($allow as $rx) if ($route && preg_match($rx, $route)) return true;
    return false;
}
add_filter('rest_enabled', function ($enabled) {
    $route = wsmb_current_rest_route();
    if (!$enabled && wsmb_route_allowed($route)) return true;
    return $enabled;
}, 999);
add_filter('rest_authentication_errors', function ($result) {
    if (!is_wp_error($result)) return $result;
    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') return $result;
    $route = wsmb_current_rest_route();
    if (wsmb_route_allowed($route)) return null;
    return $result;
}, 999);