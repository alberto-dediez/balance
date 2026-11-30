<?php

declare(strict_types=1);

namespace App\Library\Application\SystemBackup\Extract;

use App\Shared\Application\CommandBus\Command;

class ExtractSystemBackupRequest implements Command
{
    public function __construct(
        public string $outputPath,
        public string $path = '',
        public string $inputPath = '',
    ) {}
}
