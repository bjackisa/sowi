#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Apply migrations/*.sql in order (records each in `_migrations`).
 *   php bin/migrate.php            apply all pending
 *   php bin/migrate.php status     show which files have run
 */
require_once dirname(__DIR__) . '/src/bootstrap.php';

$app = Sowi\App::boot();
$pdo = $app->pdo();
$pdo->exec('CREATE TABLE IF NOT EXISTS _migrations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    filename VARCHAR(255) NOT NULL UNIQUE,
    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

$applied = array_column($pdo->query('SELECT filename FROM _migrations')->fetchAll(), 'filename');
$files = glob(dirname(__DIR__) . '/migrations/*.sql') ?: [];
sort($files);
$command = $argv[1] ?? 'apply';

foreach ($files as $file) {
    $name = basename($file);
    $done = in_array($name, $applied, true);
    if ($command === 'status') {
        echo ($done ? '[x] ' : '[ ] ') . $name . PHP_EOL;
        continue;
    }
    if ($done) {
        continue;
    }
    echo "Applying $name ... ";
    $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents($file)) ?? '';
    $statements = array_filter(array_map('trim', preg_split('/;\s*(\r?\n|$)/', $sql) ?: []));
    try {
        foreach ($statements as $statement) {
            $pdo->exec($statement);
        }
        $pdo->prepare('INSERT INTO _migrations (filename) VALUES (?)')->execute([$name]);
        echo "done (" . count($statements) . " statements)\n";
    } catch (Throwable $e) {
        echo "FAILED: " . $e->getMessage() . "\n";
        exit(1);
    }
}
if ($command !== 'status') {
    echo "Migrations up to date.\n";
}
