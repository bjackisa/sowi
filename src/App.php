<?php
declare(strict_types=1);

namespace Sowi;

/**
 * Application container: config, PDO, logging and error handling.
 * Dependency-free so it runs on ordinary shared hosting.
 */
final class App
{
    private static ?App $instance = null;
    private ?\PDO $pdo = null;

    /** @param array<string,mixed> $config */
    private function __construct(private array $config)
    {
        date_default_timezone_set((string) ($config['app']['timezone'] ?? 'America/Los_Angeles'));
    }

    public static function boot(?string $configPath = null): App
    {
        if (self::$instance) {
            return self::$instance;
        }
        $root = dirname(__DIR__);
        $configPath = $configPath ?: $root . '/config/config.local.php';
        if (!is_file($configPath)) {
            $configPath = $root . '/config/config.example.php';
        }
        self::$instance = new self(self::applyEnvOverrides(require $configPath));
        self::$instance->registerErrorHandling();
        return self::$instance;
    }

    public static function instance(): App
    {
        return self::$instance ?? self::boot();
    }

    public static function root(): string
    {
        return dirname(__DIR__);
    }

    private static function applyEnvOverrides(array $config): array
    {
        $map = [
            'SOWI_DB_HOST'       => ['db', 'host'],
            'SOWI_DB_DATABASE'   => ['db', 'database'],
            'SOWI_DB_USERNAME'   => ['db', 'username'],
            'SOWI_DB_PASSWORD'   => ['db', 'password'],
            'SOWI_HUB_SECRET'    => ['hub', 'shared_secret'],
            'SOWI_STRIPE_SECRET' => ['stripe', 'secret_key'],
            'SOWI_DEBUG'         => ['app', 'debug'],
        ];
        foreach ($map as $env => [$section, $key]) {
            $value = getenv($env);
            if ($value === false || $value === '') {
                continue;
            }
            $config[$section][$key] = $env === 'SOWI_DEBUG' ? filter_var($value, FILTER_VALIDATE_BOOLEAN) : $value;
        }
        return $config;
    }

    /** @param string|array<int,string> $path */
    public function config(string|array $path, mixed $default = null): mixed
    {
        $value = $this->config;
        foreach (is_array($path) ? $path : explode('.', $path) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return $default;
            }
            $value = $value[$key];
        }
        return $value;
    }

    public function debug(): bool
    {
        return (bool) $this->config('app.debug', false);
    }

    public function pdo(): \PDO
    {
        if ($this->pdo) {
            return $this->pdo;
        }
        $db = $this->config['db'];
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $db['host'], (int) $db['port'], $db['database'], $db['charset'] ?? 'utf8mb4');
        $this->pdo = new \PDO($dsn, $db['username'], $db['password'], [
            \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES   => false,
            \PDO::ATTR_STRINGIFY_FETCHES  => false,
        ]);
        // Pin the collation: MariaDB 11.x defaults connections to uca1400/general,
        // which cannot be compared with the tables' utf8mb4_unicode_ci.
        // Named zones are often unavailable on shared hosts, so use the current
        // Pacific offset so NOW() and stored timestamps agree with PHP.
        $offset = (new \DateTime('now', new \DateTimeZone((string) ($this->config['app']['timezone'] ?? 'America/Los_Angeles'))))->format('P');
        $this->pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '" . $offset . "'");
        return $this->pdo;
    }

    public function run(string $sql, array $params = []): \PDOStatement
    {
        $stmt = $this->pdo()->prepare($sql);
        $stmt->execute(array_values($params));
        return $stmt;
    }

    public function one(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /** @return array<int,array<string,mixed>> */
    public function all(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    public function value(string $sql, array $params = []): mixed
    {
        $v = $this->run($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    /** Run $fn inside a transaction; nested calls join the outer one. */
    public function transaction(callable $fn): mixed
    {
        $pdo = $this->pdo();
        if ($pdo->inTransaction()) {
            return $fn();
        }
        $pdo->beginTransaction();
        try {
            $result = $fn();
            $pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public function log(string $channel, string $message, array $context = []): void
    {
        $dir = self::root() . '/storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $line = sprintf("[%s] %s %s%s\n", date('c'), strtoupper($channel), $message,
            $context ? ' ' . json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '');
        @file_put_contents($dir . '/app.log', $line, FILE_APPEND | LOCK_EX);
    }

    private function registerErrorHandling(): void
    {
        error_reporting(E_ALL & ~E_DEPRECATED);
        if (PHP_SAPI === 'cli') {
            return;
        }
        ini_set('display_errors', '0');
        ini_set('log_errors', '1');
        set_exception_handler(function (\Throwable $e): void {
            $this->log('error', $e->getMessage(), ['file' => $e->getFile() . ':' . $e->getLine()]);
            $isApi = str_contains((string) ($_SERVER['REQUEST_URI'] ?? ''), '/api/');
            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: ' . ($isApi ? 'application/json' : 'text/html') . '; charset=utf-8');
            }
            $text = $this->debug() ? $e->getMessage() : 'Internal server error';
            if ($isApi) {
                echo json_encode(['api_status' => '500', 'api_version' => '1.0', 'errors' => ['error_id' => '500', 'error_text' => $text]]);
            } else {
                echo '<!doctype html><meta charset="utf-8"><title>SOWI Home Care</title><body style="font-family:system-ui,sans-serif;background:#faf6f3;color:#1a1520;display:grid;place-items:center;height:100vh;margin:0"><div style="text-align:center"><h1 style="font-weight:400">Something went wrong</h1><p>' . htmlspecialchars($text) . '</p><a href="/" style="color:#b20000">Return home</a></div>';
            }
        });
    }
}
