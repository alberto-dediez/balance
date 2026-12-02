<?php

declare(strict_types=1);

namespace App\Library\Application\SystemBackup\RestoreFiles;

use App\Shared\Application\CommandBus\CommandResponse;

class RestoreSystemBackupFilesResponse implements CommandResponse
{
    /**
     * @param list<string> $failures
     * @param list<string> $paths
     */
    public function __construct(
        public int $restored,
        public int $alreadyPresent,
        public int $missingInBackup,
        public int $excluded,
        public array $failures,
        public array $paths,
    ) {}
}
