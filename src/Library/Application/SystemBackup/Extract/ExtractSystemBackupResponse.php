<?php

declare(strict_types=1);

namespace App\Library\Application\SystemBackup\Extract;

use App\Shared\Application\CommandBus\CommandResponse;

class ExtractSystemBackupResponse implements CommandResponse
{
    public function __construct(
        public string $source,
        public string $outputPath,
        public int $size,
    ) {}
}
