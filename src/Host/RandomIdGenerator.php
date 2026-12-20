<?php

declare(strict_types=1);

namespace MenuMania\Free\Host;

use MenuMania\FreeCore\Contract\IdGenerator;

final class RandomIdGenerator implements IdGenerator
{
    public function generate(): string
    {
        return bin2hex(random_bytes(16));
    }
}
