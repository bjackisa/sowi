<?php
declare(strict_types=1);

/** SOWI Home Care back office. */

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';
require_once dirname(__DIR__, 2) . '/src/View/helpers.php';
require_once dirname(__DIR__, 2) . '/src/View/layout.php';
require_once dirname(__DIR__, 2) . '/src/View/components.php';
require_once dirname(__DIR__, 2) . '/src/View/admin.php';
require_once dirname(__DIR__, 2) . '/src/View/admin_pages.php';

use Sowi\App;
use Sowi\Service\AuthService;

App::boot();
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
    session_start();
}
header('X-Robots-Tag: noindex');

$rawPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/admin'), PHP_URL_PATH);
$path = '/' . trim((string) preg_replace('#^/admin#', '', $rawPath), '/');

function admin_redirect(string $path): never
{
    header('Location: ' . url('/admin' . ($path === '/' ? '' : $path)));
    exit;
}

function admin_cookie(string $name, string $value, int $ttl): void
{
    setcookie($name, $value, ['expires' => time() + $ttl, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
}

$staff = AuthService::staffFromToken((string) ($_COOKIE[AuthService::STAFF_COOKIE] ?? ''));
if ($staff && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    \Sowi\Service\SchedulerService::runDue();
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'login') {
        $res = AuthService::staffLogin((string) ($_POST['username'] ?? ''), (string) ($_POST['password'] ?? ''));
        if ($res['ok']) {
            admin_cookie(AuthService::STAFF_COOKIE, (string) $res['token'], 7 * 86400);
            admin_redirect('/');
        }
        admin_login_page((string) ($res['error'] ?? 'Sign in failed.'));
        exit;
    }
    if ($action === 'logout') {
        AuthService::staffLogout((string) ($_COOKIE[AuthService::STAFF_COOKIE] ?? ''));
        admin_cookie(AuthService::STAFF_COOKIE, '', -3600);
        admin_redirect('/login');
    }
    if (!$staff) {
        admin_login_page('Your session expired. Sign in again.');
        exit;
    }
    admin_handle_post($action, $staff);
}

if ($path === '/login') {
    if ($staff) {
        admin_redirect('/');
    }
    admin_login_page();
    exit;
}
if (!$staff) {
    admin_login_page();
    exit;
}

if ($path === '/' || $path === '') {
    admin_page_dashboard($staff);
    exit;
}
if (preg_match('#^/bookings/([A-Za-z0-9-]+)$#', $path, $m)) {
    admin_page_booking($staff, $m[1]);
    exit;
}
if (preg_match('#^/clients/([A-Za-z0-9-]+)$#', $path, $m)) {
    admin_page_client($staff, $m[1]);
    exit;
}
if (preg_match('#^/resources/([a-z_]+)$#', $path, $m)) {
    admin_page_resource($staff, $m[1]);
    exit;
}
$routes = [
    '/bookings' => 'admin_page_bookings',
    '/clients' => 'admin_page_clients',
    '/caregivers' => 'admin_page_caregivers',
    '/services' => 'admin_page_services',
    '/invoices' => 'admin_page_invoices',
    '/payments' => 'admin_page_payments',
    '/settlements' => 'admin_page_settlements',
    '/documents' => 'admin_page_documents',
    '/messages' => 'admin_page_messages',
    '/tax' => 'admin_page_tax',
    '/settings' => 'admin_page_settings',
    '/integrations' => 'admin_page_integrations',
    '/resources' => 'admin_page_resources',
];
if (isset($routes[$path])) {
    ($routes[$path])($staff);
    exit;
}
http_response_code(404);
admin_head('Not found', '', $staff);
echo '<div class="panel">' . admin_empty('compass', 'That admin page does not exist.') . '</div>';
admin_foot();
