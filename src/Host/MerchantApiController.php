<?php

declare(strict_types=1);

namespace MenuMania\Free\Host;

use InvalidArgumentException;

use MenuMania\Free\Http\Request;
use MenuMania\Free\Http\Response;
use MenuMania\Free\Security\AdminSession;
use MenuMania\FreeCore\Application\MenuNotFoundException;
use MenuMania\FreeCore\Domain\DomainValidationException;
use MenuMania\FreeCore\Contract\MenuConcurrencyException;
use RuntimeException;
use Throwable;

final class MerchantApiController
{
    private MenuServices $services;

    public function __construct(MenuServices $services)
    {
        $this->services = $services;
    }

    public function getMenu(Request $request): Response
    {
        try {
            AdminSession::start($request->basePath(), $this->isHttps());
            if (!AdminSession::isAuthenticated()) {
                return $this->json(['error' => 'unauthorized'], 401);
            }

            return $this->json(MenuSnapshotSerializer::merchant(
                $this->services->queries()->getMenu($this->services->menuId())
            ));
        } catch (Throwable $exception) {
            return $this->json(['error' => 'service_unavailable'], 503);
        }
    }

    /** @param array<string, mixed> $payload */
    public function mutate(Request $request, array $payload): Response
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

            $action = $this->string($payload, 'action');
            $menuId = $this->services->menuId();
            $management = $this->services->management();

            switch ($action) {
                case 'create_category':
                    $management->addCategory($menuId, $this->string($payload, 'title'));
                    break;
                case 'rename_category':
                    $management->renameCategory($menuId, $this->string($payload, 'categoryId'), $this->string($payload, 'title'));
                    break;
                case 'activate_category':
                    $management->activateCategory($menuId, $this->string($payload, 'categoryId'));
                    break;
                case 'deactivate_category':
                    $management->deactivateCategory($menuId, $this->string($payload, 'categoryId'));
                    break;
                case 'create_menu_item':
                    $management->addMenuItem(
                        $menuId,
                        $this->string($payload, 'categoryId'),
                        $this->string($payload, 'title'),
                        $this->integer($payload, 'priceToman'),
                        $this->nullableString($payload, 'description'),
                        $this->boolean($payload, 'available'),
                        $this->nullableString($payload, 'mediaReference')
                    );
                    break;
                case 'update_menu_item':
                    $management->updateMenuItem(
                        $menuId,
                        $this->string($payload, 'itemId'),
                        $this->string($payload, 'title'),
                        $this->integer($payload, 'priceToman'),
                        $this->nullableString($payload, 'description'),
                        $this->boolean($payload, 'available'),
                        $this->nullableString($payload, 'mediaReference')
                    );
                    break;
                case 'reorder_categories':
                    $management->reorderCategories($menuId, $this->stringList($payload, 'orderedCategoryIds'));
                    break;
                case 'reorder_menu_items':
                    $management->reorderMenuItemsInCategory(
                        $menuId,
                        $this->string($payload, 'categoryId'),
                        $this->stringList($payload, 'orderedItemIds')
                    );
                    break;
                case 'move_menu_item':
                    $management->moveMenuItem(
                        $menuId,
                        $this->string($payload, 'itemId'),
                        $this->string($payload, 'destinationCategoryId')
                    );
                    break;
                case 'activate_menu_item':
                    $management->activateMenuItem($menuId, $this->string($payload, 'itemId'));
                    break;
                case 'deactivate_menu_item':
                    $management->deactivateMenuItem($menuId, $this->string($payload, 'itemId'));
                    break;
                default:
                    return $this->json(['error' => 'unknown_action'], 400);
            }

            return $this->json([
                'ok' => true,
                'menu' => MenuSnapshotSerializer::merchant(
                    $this->services->queries()->getMenu($menuId)
                ),
            ]);
        } catch (InvalidArgumentException $exception) {
            return $this->json(['error' => 'invalid_input'], 422);
        } catch (DomainValidationException $exception) {
            return $this->json(['error' => 'domain_validation_failed'], 422);
        } catch (MenuNotFoundException $exception) {
            return $this->json(['error' => 'menu_not_found'], 404);
        } catch (MenuConcurrencyException $exception) {
            return $this->json(['error' => 'concurrent_change'], 409);
        } catch (Throwable $exception) {
            return $this->json(['error' => 'service_unavailable'], 503);
        }
    }

    /** @param array<string, mixed> $payload */
    private function string(array $payload, string $key): string
    {
        if (!isset($payload[$key]) || !is_string($payload[$key]) || trim($payload[$key]) === '' || strlen($payload[$key]) > 4096) {
            throw new InvalidArgumentException('Invalid string field.');
        }
        return trim($payload[$key]);
    }

    /** @param array<string, mixed> $payload */
    private function integer(array $payload, string $key): int
    {
        if (!isset($payload[$key]) || !is_int($payload[$key]) || $payload[$key] < 0) {
            throw new InvalidArgumentException('Invalid integer field.');
        }
        return $payload[$key];
    }

    /** @param array<string, mixed> $payload */
    private function boolean(array $payload, string $key): bool
    {
        if (!array_key_exists($key, $payload) || !is_bool($payload[$key])) {
            throw new InvalidArgumentException('Invalid boolean field.');
        }
        return $payload[$key];
    }

    /** @param array<string, mixed> $payload */
    private function nullableString(array $payload, string $key): ?string
    {
        if (!array_key_exists($key, $payload) || $payload[$key] === null) {
            return null;
        }
        if (!is_string($payload[$key]) || strlen($payload[$key]) > 8192) {
            throw new InvalidArgumentException('Invalid optional string field.');
        }
        $value = trim($payload[$key]);
        return $value === '' ? null : $value;
    }

    /** @param array<string, mixed> $payload
     *  @return string[]
     */
    private function stringList(array $payload, string $key): array
    {
        if (!isset($payload[$key]) || !is_array($payload[$key]) || count($payload[$key]) > 1000) {
            throw new InvalidArgumentException('Invalid identifier list.');
        }
        $result = [];
        foreach ($payload[$key] as $value) {
            if (!is_string($value) || trim($value) === '' || strlen($value) > 256) {
                throw new InvalidArgumentException('Invalid identifier list.');
            }
            $result[] = trim($value);
        }
        return $result;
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

    private function isHttps(): bool
    {
        $value = isset($_SERVER['HTTPS']) && is_string($_SERVER['HTTPS'])
            ? strtolower($_SERVER['HTTPS'])
            : '';
        return $value !== '' && $value !== 'off' && $value !== '0';
    }
}
