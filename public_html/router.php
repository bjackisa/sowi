<?php
declare(strict_types=1);

/** Router for the PHP built-in server: php -S 127.0.0.1:8080 router.php */
$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$file = __DIR__ . $path;
if ($path !== '/' && is_file($file)) {
    return false;
}
if (str_starts_with($path, '/api/')) {
    require __DIR__ . '/api/index.php';
    return true;
}
require __DIR__ . '/index.php';
return true;
