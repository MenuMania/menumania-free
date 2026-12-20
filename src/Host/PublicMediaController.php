<?php

declare(strict_types=1);

namespace MenuMania\Free\Host;

use finfo;
use MenuMania\Free\Http\Request;
use MenuMania\Free\Http\Response;
use Throwable;

final class PublicMediaController
{
    private MenuServices $services;

    public function __construct(MenuServices $services)
    {
        $this->services = $services;
    }

    public function serve(Request $request, string $reference): Response
    {
        if ($request->method() !== 'GET' || preg_match('/^[a-f0-9]{32}$/D', $reference) !== 1) {
            return $this->notFound();
        }

        try {
            $menu = MenuSnapshotSerializer::merchant(
                $this->services->queries()->getMenu($this->services->menuId())
            );
            if (($menu['active'] ?? false) !== true) {
                return $this->notFound();
            }

            $isPubliclyReferenced = false;
            foreach ($menu['categories'] as $category) {
                if (($category['active'] ?? false) !== true) {
                    continue;
                }
                foreach ($category['items'] as $item) {
                    if (($item['active'] ?? false) === true && ($item['mediaReference'] ?? null) === $reference) {
                        $isPubliclyReferenced = true;
                        break 2;
                    }
                }
            }
            if (!$isPubliclyReferenced) {
                return $this->notFound();
            }

            $contents = $this->services->mediaStorage()->retrieve($reference);
            if ($contents === null) {
                return $this->notFound();
            }
            $detector = new finfo(FILEINFO_MIME_TYPE);
            $mediaType = $detector->buffer($contents);
            if (!is_string($mediaType) || !in_array($mediaType, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                return $this->notFound();
            }

            return new Response($contents, 200, [
                'Content-Type' => $mediaType,
                'Content-Length' => (string) strlen($contents),
                'Cache-Control' => 'public, max-age=3600, immutable',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Disposition' => 'inline',
            ]);
        } catch (Throwable $exception) {
            return $this->notFound();
        }
    }

    private function notFound(): Response
    {
        return new Response('Not Found', 404, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
