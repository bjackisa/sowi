<?php
declare(strict_types=1);

/**
 * PSR-4-ish autoloader for the Sowi namespace, on plain shared hosting
 * without Composer (same approach as the Jackisa License Hub, Zuli and OEI).
 */
$composer = dirname(__DIR__) . '/vendor/autoload.php';
if (is_file($composer)) {
    require_once $composer;
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'Sowi\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require_once __DIR__ . '/App.php';
require_once __DIR__ . '/View/helpers.php';
foreach (['schema.php', 'layout.php', 'components.php'] as $view) {
    if (is_file(__DIR__ . '/View/' . $view)) {
        require_once __DIR__ . '/View/' . $view;
    }
}
