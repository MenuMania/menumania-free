<?php

declare(strict_types=1);

namespace MenuMania\Free\Http;

final class Response
{
    private int $status;
    private string $body;
    private array $headers;

    public function __construct(string $body = '', int $status = 200, array $headers = [])
    {
        $this->status = $status;
        $this->body = $body;
        $this->headers = array_merge(
            ['Content-Type' => 'text/html; charset=UTF-8'],
            $headers,
            [
                'X-Content-Type-Options' => 'nosniff',
                'Referrer-Policy' => 'strict-origin-when-cross-origin',
                'X-Frame-Options' => 'DENY',
                'Cache-Control' => 'no-store',
                'Content-Security-Policy' => "default-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'; object-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:",
                'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
            ]
        );
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        echo $this->body;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function headers(): array
    {
        return $this->headers;
    }
}
