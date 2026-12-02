<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain\Model\SystemBackup;

use App\Library\Domain\Model\SystemBackup\BackupSourceFile;
use App\Library\Domain\Model\SystemBackup\SystemBackupFile;

class SystemBackupFileMother
{
    public static function forPath(
        string $path,
        int $size = 10,
        ?\DateTimeImmutable $modifiedAt = null,
        ?\DateTimeImmutable $backedUpAt = null,
    ): SystemBackupFile {
        return new SystemBackupFile(
            $path,
            $size,
            $modifiedAt ?? new \DateTimeImmutable('2026-11-01 10:00:00'),
            $backedUpAt ?? new \DateTimeImmutable('2026-11-01 04:30:00'),
        );
    }

    public static function removedAt(string $path, \DateTimeImmutable $at): SystemBackupFile
    {
        $file = self::forPath($path);
        $file->markRemoved($at);

        return $file;
    }

    public static function sourceFile(
        string $path,
        int $size = 10,
        ?\DateTimeImmutable $modifiedAt = null,
        string $absolutePath = '',
    ): BackupSourceFile {
        return new BackupSourceFile(
            $path,
            '' === $absolutePath ? '/project/' . $path : $absolutePath,
            $size,
            $modifiedAt ?? new \DateTimeImmutable('2026-11-01 10:00:00'),
        );
    }
}
