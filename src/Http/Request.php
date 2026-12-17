<?php
declare(strict_types=1);

namespace Sowi\Http;

/** Immutable view of the current HTTP request (JSON, form or query input). */
final class Request
{
    /** @param array<string,mixed> $input  @param array<string,string> $headers */
    public function __construct(
        private string $method,
        private string $path,
        private array $query,
        private array $input,
        private array $headers,
        private string $raw,
    ) {
    }

    public static function fromGlobals(string $stripPrefix = ''): self
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ($method === 'POST' && !empty($_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'])) {
            $override = strtoupper((string) $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE']);
            if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
                $method = $override;
            }
        }
        $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
        if ($stripPrefix !== '' && str_starts_with($path, $stripPrefix)) {
            $path = substr($path, strlen($stripPrefix)) ?: '/';
        }
        $path = '/' . trim($path, '/');

        $raw = (string) file_get_contents('php://input');
        $input = [];
        $type = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
        if (str_contains($type, 'application/json') && $raw !== '') {
            $decoded = json_decode($raw, true);
            $input = is_array($decoded) ? $decoded : [];
        } elseif ($method === 'POST') {
            $input = $_POST;
        } elseif ($raw !== '') {
            parse_str($raw, $input);
        }

        $headers = [];
        foreach ($_SERVER as $k => $v) {
            if (str_starts_with($k, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($k, 5)))] = (string) $v;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }
        return new self($method, $path, $_GET, $input, $headers, $raw);
    }

    public function method(): string { return $this->method; }
    public function path(): string { return $this->path; }
    public function raw(): string { return $this->raw; }

    public function header(string $name, ?string $default = null): ?string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    public function bearer(): ?string
    {
        $h = $this->header('authorization', '');
        return preg_match('/^Bearer\s+(\S+)$/i', (string) $h, $m) ? $m[1] : null;
    }

    /** Body first, then query string. Supports dot paths: "delivery.region_id". */
    public function input(string $key, mixed $default = null): mixed
    {
        foreach ([$this->input, $this->query] as $source) {
            $value = $source;
            $found = true;
            foreach (explode('.', $key) as $part) {
                if (is_array($value) && array_key_exists($part, $value)) {
                    $value = $value[$part];
                } else {
                    $found = false;
                    break;
                }
            }
            if ($found) {
                return $value;
            }
        }
        return $default;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    /** @return array<string,mixed> */
    public function all(): array
    {
        return array_merge($this->query, $this->input);
    }

    /** @return array<string,mixed> */
    public function body(): array
    {
        return $this->input;
    }

    public function string(string $key, string $default = ''): string
    {
        $v = $this->input($key);
        return is_scalar($v) ? trim((string) $v) : $default;
    }

    public function int(string $key, int $default = 0): int
    {
        $v = $this->input($key);
        return is_numeric($v) ? (int) $v : $default;
    }

    public function float(string $key, float $default = 0.0): float
    {
        $v = $this->input($key);
        return is_numeric($v) ? (float) $v : $default;
    }

    public function bool(string $key, bool $default = false): bool
    {
        $v = $this->input($key);
        if ($v === null) {
            return $default;
        }
        return filter_var($v, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
    }

    public function has(string $key): bool
    {
        return $this->input($key, "\0missing") !== "\0missing";
    }

    public function ip(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    public function userAgent(): string
    {
        return substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    }

    public function cookie(string $name): ?string
    {
        $v = $_COOKIE[$name] ?? null;
        return is_string($v) ? $v : null;
    }
}
