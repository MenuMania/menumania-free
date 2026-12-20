<?php

declare(strict_types=1);

namespace MenuMania\Free\Http;

use InvalidArgumentException;

final class Router
{
    private array $routes = [];

    public function add(string $method, string $path, callable $handler): void
    {
        $method = strtoupper(trim($method));
        if ($method === '' || preg_match('/^[A-Z]+$/D', $method) !== 1) {
            throw new InvalidArgumentException('Invalid route method.');
        }
        if ($path === '' || $path[0] !== '/' || strpos($path, '?') !== false || strpos($path, '#') !== false) {
            throw new InvalidArgumentException('Route path must be an absolute path without query or fragment.');
        }

        $key = $method . ' ' . $path;
        if (isset($this->routes[$key])) {
            throw new InvalidArgumentException('Duplicate route: ' . $key);
        }

        $this->routes[$key] = $handler;
    }

    public function dispatch(Request $request): Response
    {
        $key = $request->method() . ' ' . $request->path();
        if (!isset($this->routes[$key])) {
            return new Response('Not Found', 404, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        $response = ($this->routes[$key])($request);
        if (!$response instanceof Response) {
            return new Response('Internal Server Error', 500, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        return $response;
    }
}
