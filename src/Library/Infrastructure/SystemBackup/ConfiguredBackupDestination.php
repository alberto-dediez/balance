<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\SystemBackup;

use App\Library\Domain\Model\SystemBackup\BackupDestination;

final class ConfiguredBackupDestination implements BackupDestination
{
    /** @param array<string, string> $locations */
    public function __construct(private readonly string $driver, private readonly array $locations) {}

    public function driver(): string
    {
        return $this->driver;
    }

    public function location(): string
    {
        return rtrim(trim($this->locations[$this->driver] ?? ''), '/');
    }
}
