<?php

declare(strict_types=1);

namespace MenuMania\Free\Host;

use DateTimeImmutable;
use MenuMania\FreeCore\Contract\Clock;

final class SystemClock implements Clock
{
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now');
    }
}
