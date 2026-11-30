<?php

declare(strict_types=1);

namespace App\Library\Application\SystemBackup\RestoreFiles;

use App\Shared\Application\CommandBus\Command;

class RestoreSystemBackupFilesRequest implements Command
{
    public function __construct(
        public bool $dryRun = false,
        public bool $overwrite = false,
        public string $pathPrefix = '',
        public int $batchSize = 200,
        public int $maxFailures = 20,
    ) {}
}
