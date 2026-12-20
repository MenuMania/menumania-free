<?php

declare(strict_types=1);

namespace MenuMania\Free\Host;

use MenuMania\Free\Http\Request;
use MenuMania\Free\Http\Response;
use MenuMania\FreeCore\Updater\Contract\MaintenanceGate;
use Throwable;

final class MaintenanceWriteGuard
{
    private MaintenanceGate $gate;
    private FileWriteQuiescenceController $quiescence;

    public function __construct(MaintenanceGate $gate, FileWriteQuiescenceController $quiescence)
    {
        $this->gate = $gate;
        $this->quiescence = $quiescence;
    }

    public function dispatch(Request $request, callable $handler): Response
    {
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            $response = $handler();
            return $response instanceof Response ? $response : new Response('Internal Server Error', 500);
        }

        try {
            if (!$this->quiescence->acquireRequestLock()) {
                return self::maintenanceResponse();
            }
        } catch (Throwable $exception) {
            return self::maintenanceResponse();
        }

        try {
            try {
                if ($this->gate->isActive()) {
                    return self::maintenanceResponse();
                }
            } catch (Throwable $exception) {
                return self::maintenanceResponse();
            }

            $response = $handler();
            return $response instanceof Response ? $response : new Response('Internal Server Error', 500);
        } finally {
            $this->quiescence->releaseRequestLock();
        }
    }

    private static function maintenanceResponse(): Response
    {
        return new Response(
            'Service temporarily unavailable for maintenance.',
            503,
            [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Retry-After' => '60',
            ]
        );
    }
}
