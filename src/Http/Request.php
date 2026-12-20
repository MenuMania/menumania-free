<?php

declare(strict_types=1);

namespace MenuMania\Free\Http;

use InvalidArgumentException;

final class Request
{
    private string $method;
    private string $path;
    private string $basePath;

    private function __construct(string $method, string $path, string $basePath)
    {
        $this->method = $method;
        $this->path = $path;
        $this->basePath = $basePath;
    }

    public static function fromGlobals(): self
    {
        $method = isset($_SERVER['REQUEST_METHOD']) ? (string) $_SERVER['REQUEST_METHOD'] : 'GET';
        $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/';
        $scriptName = isset($_SERVER['SCRIPT_NAME']) ? (string) $_SERVER['SCRIPT_NAME'] : '/index.php';

        return self::fromUri($method, $uri, $scriptName);
    }

    public static function fromUri(string $method, string $uri, string $scriptName): self
    {
        $method = strtoupper(trim($method));
        if ($method === '' || preg_match('/^[A-Z]+$/D', $method) !== 1) {
            throw new InvalidArgumentException('Invalid HTTP method.');
        }

        $uriPath = parse_url($uri, PHP_URL_PATH);
        if (!is_string($uriPath) || $uriPath === '' || $uriPath[0] !== '/') {
            throw new InvalidArgumentException('Invalid request URI.');
        }

        $decodedPath = rawurldecode($uriPath);
        if (strpos($decodedPath, "\0") !== false || strpos($decodedPath, '\\') !== false || preg_match('/[\x00-\x1F\x7F]/', $decodedPath) === 1) {
            throw new InvalidArgumentException('Invalid request path.');
        }

        $basePath = self::basePathFromScriptName($scriptName);
        if ($basePath !== '') {
            if ($decodedPath === $basePath) {
                $decodedPath = '/';
            } elseif (strpos($decodedPath, $basePath . '/') === 0) {
                $decodedPath = substr($decodedPath, strlen($basePath));
            } else {
                throw new InvalidArgumentException('Request path is outside the application base path.');
            }
        }

        $segments = explode('/', $decodedPath);
        foreach ($segments as $segment) {
            if ($segment === '.' || $segment === '..') {
                throw new InvalidArgumentException('Path traversal is not allowed.');
            }
        }

        $path = '/' . trim($decodedPath, '/');
        if ($path === '/') {
            $path = '/';
        }

        return new self($method, $path, $basePath);
    }

    private static function basePathFromScriptName(string $scriptName): string
    {
        if ($scriptName === '' || $scriptName[0] !== '/') {
            throw new InvalidArgumentException('Invalid script name.');
        }

        $directory = str_replace('\\', '/', dirname($scriptName));
        if ($directory === '/' || $directory === '.' || $directory === '') {
            return '';
        }

        $directory = '/' . trim($directory, '/');
        if (strpos($directory, '/..') !== false || strpos($directory, '/.') !== false) {
            throw new InvalidArgumentException('Invalid application base path.');
        }

        return $directory;
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function basePath(): string
    {
        return $this->basePath;
    }
}
