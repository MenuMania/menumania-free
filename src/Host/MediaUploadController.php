<?php

declare(strict_types=1);

namespace MenuMania\Free\Host;

use MenuMania\Free\Http\Request;
use MenuMania\Free\Http\Response;
use MenuMania\Free\Security\AdminSession;
use Throwable;

final class MediaUploadController
{
    private MenuServices $services;

    public function __construct(MenuServices $services)
    {
        $this->services = $services;
    }

    public function store(Request $request, string $contents, string $mediaType): Response
    {
        try {
            AdminSession::start($request->basePath(), $this->isHttps());
            if (!AdminSession::isAuthenticated()) {
                return $this->json(['error' => 'unauthorized'], 401);
            }
            $token = isset($_SERVER['HTTP_X_CSRF_TOKEN']) && is_string($_SERVER['HTTP_X_CSRF_TOKEN'])
                ? $_SERVER['HTTP_X_CSRF_TOKEN']
                : '';
            if ($request->method() !== 'POST' || !AdminSession::verifyCsrf($token)) {
                return $this->json(['error' => 'csrf_rejected'], 403);
            }

            $reference = $this->services->mediaStorage()->store($contents, $mediaType);
            return $this->json([
                'reference' => $reference,
                'imageUrl' => $request->basePath() . '/media?ref=' . rawurlencode($reference),
            ], 201);
        } catch (Throwable $exception) {
            return $this->json(['error' => 'media_upload_rejected'], 422);
        }
    }

    /** @param array<string, mixed> $data */
    private function json(array $data, int $status = 200): Response
    {
        return new Response(
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            $status,
            ['Content-Type' => 'application/json; charset=UTF-8', 'Cache-Control' => 'no-store']
        );
    }

    private function isHttps(): bool
    {
        $value = isset($_SERVER['HTTPS']) && is_string($_SERVER['HTTPS'])
            ? strtolower($_SERVER['HTTPS'])
            : '';
        return $value !== '' && $value !== 'off' && $value !== '0';
    }
}
