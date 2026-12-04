<?php

declare(strict_types=1);

namespace App\Library\Domain\Model\SystemBackup;

interface BackupDestination
{
    public function driver(): string;

    public function location(): string;
}
