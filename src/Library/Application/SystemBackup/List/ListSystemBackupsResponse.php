<?php

declare(strict_types=1);

namespace App\Library\Application\SystemBackup\List;

use App\Library\Domain\Model\SystemBackup\SystemBackup;

class ListSystemBackupsResponse
{
    /** @param array<SystemBackup> $systemBackups */
    public function __construct(
        public array $systemBackups = [],
        public int $totalResults = 0,
        public bool $enabled = false,
    ) {}
}
