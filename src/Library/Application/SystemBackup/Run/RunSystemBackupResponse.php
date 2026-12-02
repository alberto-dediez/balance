<?php

declare(strict_types=1);

namespace App\Library\Application\SystemBackup\Run;

use App\Library\Domain\Model\SystemBackup\SystemBackupStatus;
use App\Shared\Application\CommandBus\CommandResponse;

class RunSystemBackupResponse implements CommandResponse
{
    /**
     * @param list<string> $failures
     */
    public function __construct(
        public bool $enabled,
        public ?SystemBackupStatus $status,
        public ?string $dumpPath,
        public ?int $dumpSize,
        public int $filesCopied,
        public int $filesUnchanged,
        public int $filesRemoved,
        public int $filesFailed,
        public int $dumpsPurged,
        public int $filesPurged,
        public array $failures,
    ) {}
}
