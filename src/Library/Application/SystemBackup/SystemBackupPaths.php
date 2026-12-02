<?php

declare(strict_types=1);

namespace App\Library\Application\SystemBackup;

use App\Library\Domain\Model\SystemBackup\SystemBackupException;

class SystemBackupPaths
{
    public function __construct(private readonly string $platform) {}

    public function assertConfigured(): void
    {
        if (1 !== preg_match('/^[a-z0-9-]+$/', $this->platform)) {
            throw new SystemBackupException('The system backup platform (SYSTEM_BACKUP_PLATFORM) is missing or invalid: use only lowercase letters, digits and hyphens');
        }
    }

    public function dump(\DateTimeImmutable $now): string
    {
        return $this->databasePath($now, 'sql.gz.enc');
    }

    public function secrets(\DateTimeImmutable $now): string
    {
        return $this->databasePath($now, 'secrets.enc');
    }

    public function file(string $path): string
    {
        return sprintf('%s/files/%s.enc', $this->platform, ltrim($path, '/'));
    }

    private function databasePath(\DateTimeImmutable $now, string $extension): string
    {
        $utc = $now->setTimezone(new \DateTimeZone('UTC'));

        return sprintf('%s/database/%s/%s.%s', $this->platform, $utc->format('Y/m'), $utc->format('Ymd-His'), $extension);
    }
}
