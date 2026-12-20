<?php

declare(strict_types=1);

namespace MenuMania\Free\Host;

use InvalidArgumentException;
use MenuMania\Free\Http\Request;
use MenuMania\Free\Http\Response;
use MenuMania\Free\Security\AdminSession;
use MenuMania\FreeCore\Contract\MenuConcurrencyException;
use MenuMania\FreeCore\Infrastructure\Filesystem\FileMenuBackupException;
use Throwable;

final class MenuBackupController
{
    private MenuServices $services;

    public function __construct(MenuServices $services)
    {
        $this->services = $services;
    }

    public function list(Request $request): Response
    {
        try {
            AdminSession::start($request->basePath(), $this->isHttps());
            if (!AdminSession::isAuthenticated()) {
                return $this->json(['error' => 'unauthorized'], 401);
            }

            $backups = [];
            foreach ($this->services->backupCatalog()->backupIds() as $backupId) {
                try {
                    $info = $this->services->backupManager()->inspect($backupId);
                    if ($info->menuId() !== $this->services->menuId()) {
                        $backups[] = ['backupId' => $backupId, 'status' => 'invalid'];
                        continue;
                    }
                    $backups[] = [
                        'backupId' => $info->backupId(),
                        'createdAt' => $info->createdAt(),
                        'menuId' => $info->menuId(),
                        'checksum' => $info->checksum(),
                        'status' => 'valid',
                    ];
                } catch (Throwable $exception) {
                    $backups[] = ['backupId' => $backupId, 'status' => 'invalid'];
                }
            }

            usort($backups, static function (array $left, array $right): int {
                return strcmp(
                    isset($right['createdAt']) && is_string($right['createdAt']) ? $right['createdAt'] : '',
                    isset($left['createdAt']) && is_string($left['createdAt']) ? $left['createdAt'] : ''
                );
            });
            return $this->json(['backups' => $backups]);
        } catch (Throwable $exception) {
            return $this->json(['error' => 'service_unavailable'], 503);
        }
    }

    public function create(Request $request): Response
    {
        try {
            $authorization = $this->authorizeWrite($request);
            if ($authorization !== null) {
                return $authorization;
            }

            $backupId = $this->services->backupManager()->createBackup($this->services->menuId());
            $this->services->backupCatalog()->register($backupId);
            $info = $this->services->backupManager()->inspect($backupId);
            if ($info->menuId() !== $this->services->menuId()) {
                return $this->json(['error' => 'backup_rejected'], 422);
            }

            return $this->json([
                'ok' => true,
                'backup' => [
                    'backupId' => $info->backupId(),
                    'createdAt' => $info->createdAt(),
                    'menuId' => $info->menuId(),
                    'checksum' => $info->checksum(),
                    'status' => 'valid',
                ],
            ], 201);
        } catch (FileMenuBackupException $exception) {
            return $this->json(['error' => 'backup_failed'], 422);
        } catch (Throwable $exception) {
            return $this->json(['error' => 'service_unavailable'], 503);
        }
    }

    /** @param array<string, mixed> $payload */
    public function restore(Request $request, array $payload): Response
    {
        try {
            $authorization = $this->authorizeWrite($request);
            if ($authorization !== null) {
                return $authorization;
            }

            $backupId = isset($payload['backupId']) && is_string($payload['backupId'])
                ? trim($payload['backupId'])
                : '';
            if (preg_match('/^[a-f0-9]{32}$/D', $backupId) !== 1) {
                throw new InvalidArgumentException('Invalid backup identifier.');
            }
            if (!in_array($backupId, $this->services->backupCatalog()->backupIds(), true)) {
                return $this->json(['error' => 'backup_not_found'], 404);
            }

            $info = $this->services->backupManager()->inspect($backupId);
            if ($info->menuId() !== $this->services->menuId()) {
                return $this->json(['error' => 'backup_not_found'], 404);
            }
            $this->services->backupManager()->restore($backupId);

            return $this->json(['ok' => true]);
        } catch (InvalidArgumentException $exception) {
            return $this->json(['error' => 'invalid_backup_id'], 422);
        } catch (MenuConcurrencyException $exception) {
            return $this->json(['error' => 'concurrent_change'], 409);
        } catch (FileMenuBackupException $exception) {
            return $this->json(['error' => 'backup_invalid'], 422);
        } catch (Throwable $exception) {
            return $this->json(['error' => 'service_unavailable'], 503);
        }
    }

    private function authorizeWrite(Request $request): ?Response
    {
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
        return null;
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
