<?php

declare(strict_types=1);

namespace Gallery\Http;

final class Router
{
    /** @var list<array{method: string, regex: string, handler: callable}> */
    private array $routes = [];

    /**
     * Register a route. "{id}" matches digits, "{token}" matches hex.
     */
    public function add(string $method, string $pattern, callable $handler): void
    {
        $regex = preg_replace(['/\{id\}/', '/\{token\}/'], ['(\d+)', '([a-f0-9]{16,128})'], $pattern);
        $this->routes[] = ['method' => $method, 'regex' => '#^' . $regex . '$#', 'handler' => $handler];
    }

    /**
     * @return array{0: callable, 1: list<string>}|null Handler and captured parameters, or null.
     */
    public function match(string $method, string $path, bool &$methodNotAllowed = false): ?array
    {
        $methodNotAllowed = false;
        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $path, $m) !== 1) {
                continue;
            }
            if ($route['method'] !== $method && !($route['method'] === 'GET' && $method === 'HEAD')) {
                $methodNotAllowed = true;
                continue;
            }
            return [$route['handler'], array_slice($m, 1)];
        }
        return null;
    }
}
