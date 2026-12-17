<?php
declare(strict_types=1);

namespace Sowi\Http;

/**
 * Path router with {placeholders}. Each route also carries documentation
 * metadata, from which GET /api/v1/openapi.json is generated: so the docs
 * can never drift from the routes that actually exist.
 */
final class Router
{
    /** @var array<int,array<string,mixed>> */
    private array $routes = [];
    private string $group = '';
    private string $tag = 'General';

    /**
     * @param array{summary?:string, auth?:string, tag?:string, body?:array, query?:array, description?:string} $doc
     *   auth: public | customer | customer? (optional) | staff | api_key:<scope> | staff_or_key:<scope> | jpesa
     */
    public function add(string $method, string $pattern, callable $handler, array $doc = []): void
    {
        $pattern = $this->group . $pattern;
        $params = [];
        $regex = preg_replace_callback('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', function ($m) use (&$params) {
            $params[] = $m[1];
            return '([^/]+)';
        }, $pattern);
        $this->routes[] = [
            'method' => strtoupper($method), 'pattern' => $pattern, 'regex' => '#^' . $regex . '$#',
            'params' => $params, 'handler' => $handler, 'doc' => $doc + ['tag' => $this->tag],
        ];
    }

    public function group(string $prefix, string $tag, callable $define): void
    {
        [$prevGroup, $prevTag] = [$this->group, $this->tag];
        $this->group .= $prefix;
        $this->tag = $tag;
        $define($this);
        [$this->group, $this->tag] = [$prevGroup, $prevTag];
    }

    public function get(string $p, callable $h, array $d = []): void { $this->add('GET', $p, $h, $d); }
    public function post(string $p, callable $h, array $d = []): void { $this->add('POST', $p, $h, $d); }
    public function put(string $p, callable $h, array $d = []): void { $this->add('PUT', $p, $h, $d); }
    public function patch(string $p, callable $h, array $d = []): void { $this->add('PATCH', $p, $h, $d); }
    public function delete(string $p, callable $h, array $d = []): void { $this->add('DELETE', $p, $h, $d); }

    /** @return array<int,array<string,mixed>> */
    public function routes(): array
    {
        return $this->routes;
    }

    public function dispatch(Request $request): void
    {
        $path = $request->path();
        $method = $request->method() === 'HEAD' ? 'GET' : $request->method();
        $allowed = [];
        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $path, $m)) {
                continue;
            }
            if ($route['method'] !== $method) {
                $allowed[] = $route['method'];
                continue;
            }
            array_shift($m);
            $args = array_combine($route['params'], array_map('urldecode', $m)) ?: [];
            ($route['handler'])($request, $args);
            return;
        }
        if ($allowed) {
            header('Allow: ' . implode(', ', array_unique($allowed)));
            Response::error('405', 'Method not allowed: ' . $method . ' ' . $path, 405);
        }
        Response::error('404', 'Endpoint not found: ' . $method . ' ' . $path, 404);
    }
}
