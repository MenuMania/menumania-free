<?php

declare(strict_types=1);

namespace MenuMania\Free\Host;

use MenuMania\Free\Http\Request;
use MenuMania\Free\Http\Response;
use Throwable;

final class PublicMenuController
{
    private MenuServices $services;

    public function __construct(MenuServices $services)
    {
        $this->services = $services;
    }

    public function document(Request $request): Response
    {
        if ($request->method() !== 'GET') {
            return $this->json(['error' => 'method_not_allowed'], 405);
        }

        try {
            $view = $this->services->queries()->getMenu($this->services->menuId());
            $document = MenuSnapshotSerializer::guest($view, static function (string $reference) use ($request): ?string {
                return $request->basePath() . '/media?ref=' . rawurlencode($reference);
            });

            if ($document['menu']['active'] !== true) {
                $document['menu']['categories'] = [];
            } else {
                $document['menu']['categories'] = array_values(array_map(
                    static function (array $category): array {
                        $category['items'] = array_values(array_filter(
                            $category['items'],
                            static function (array $item): bool {
                                return $item['active'] === true;
                            }
                        ));
                        return $category;
                    },
                    array_filter(
                        $document['menu']['categories'],
                        static function (array $category): bool {
                            return $category['active'] === true;
                        }
                    )
                ));
            }

            return $this->json($document);
        } catch (Throwable $exception) {
            return $this->json(['error' => 'menu_unavailable'], 503);
        }
    }

    /** @param array<string, mixed> $data */
    private function json(array $data, int $status = 200): Response
    {
        return new Response(
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            $status,
            ['Content-Type' => 'application/json; charset=UTF-8']
        );
    }
}
