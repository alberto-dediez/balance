<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain\Model\SystemBackup;

use App\Library\Domain\Model\SystemBackup\BackupFailure;
use App\Library\Domain\Model\SystemBackup\SystemBackup;
use App\Library\Domain\Model\SystemBackup\SystemBackupId;
use App\Library\Domain\Model\SystemBackup\SystemBackupStatus;

class SystemBackupMother
{
    public static function running(?\DateTimeImmutable $startedAt = null, ?SystemBackupId $id = null): SystemBackup
    {
        return new SystemBackup(
            id: $id ?? SystemBackupId::generate(),
            startedAt: $startedAt ?? new \DateTimeImmutable('NOW'),
        );
    }

    public static function completed(\DateTimeImmutable $startedAt, SystemBackupStatus $status = SystemBackupStatus::Completed, ?SystemBackupId $id = null): SystemBackup
    {
        return new SystemBackup(
            id: $id ?? SystemBackupId::generate(),
            status: $status,
            startedAt: $startedAt,
            finishedAt: $startedAt->modify('+5 minutes'),
            dumpPath: self::dumpPath($startedAt),
            dumpSize: 2048,
            dumpChecksum: hash('sha256', 'dump'),
            secretsPath: self::secretsPath($startedAt),
            filesCopied: 3,
            filesUnchanged: 7,
            error: SystemBackupStatus::CompletedWithErrors === $status ? 'a file failed' : null,
            filesFailed: SystemBackupStatus::CompletedWithErrors === $status ? 1 : 0,
        );
    }

    public static function failed(\DateTimeImmutable $startedAt, ?SystemBackupId $id = null): SystemBackup
    {
        return new SystemBackup(
            id: $id ?? SystemBackupId::generate(),
            status: SystemBackupStatus::Failed,
            startedAt: $startedAt,
            finishedAt: $startedAt->modify('+1 minute'),
            error: 'mysqldump: command not found',
        );
    }

    /**
     * @param list<BackupFailure> $failures
     */
    public static function completedWithFailures(
        \DateTimeImmutable $startedAt,
        array $failures,
        string $storageDriver = 'local',
        string $storageLocation = '/backups/system',
        ?SystemBackupId $id = null,
    ): SystemBackup {
        $systemBackup = SystemBackup::start($id ?? SystemBackupId::generate(), $startedAt, $storageDriver, $storageLocation);
        $systemBackup->complete(
            dumpPath: self::dumpPath($startedAt),
            dumpSize: 2048,
            dumpChecksum: hash('sha256', 'dump'),
            secretsPath: self::secretsPath($startedAt),
            filesCopied: 3,
            filesUnchanged: 7,
            filesRemoved: 0,
            filesFailed: count($failures),
            failures: $failures,
            finishedAt: $startedAt->modify('+5 minutes'),
        );
        $systemBackup->clearEvents();

        return $systemBackup;
    }

    /**
     * @param list<BackupFailure> $failures
     */
    public static function failedWithFailures(
        \DateTimeImmutable $startedAt,
        string $error,
        array $failures,
        string $storageDriver = 'local',
        string $storageLocation = '/backups/system',
        ?SystemBackupId $id = null,
    ): SystemBackup {
        $systemBackup = SystemBackup::start($id ?? SystemBackupId::generate(), $startedAt, $storageDriver, $storageLocation);
        $systemBackup->fail(
            error: $error,
            failures: $failures,
            filesCopied: 0,
            filesUnchanged: 0,
            filesRemoved: 0,
            filesFailed: 0,
            finishedAt: $startedAt->modify('+1 minute'),
        );
        $systemBackup->clearEvents();

        return $systemBackup;
    }

    public static function purged(\DateTimeImmutable $startedAt): SystemBackup
    {
        $systemBackup = self::completed($startedAt);
        $systemBackup->markDumpPurged($startedAt->modify('+15 days'));
        $systemBackup->clearEvents();

        return $systemBackup;
    }

    public static function dumpPath(\DateTimeImmutable $startedAt, string $platform = 'test'): string
    {
        return sprintf('%s/database/%s/%s.sql.gz.enc', $platform, $startedAt->format('Y/m'), $startedAt->format('Ymd-His'));
    }

    public static function secretsPath(\DateTimeImmutable $startedAt, string $platform = 'test'): string
    {
        return sprintf('%s/database/%s/%s.secrets.enc', $platform, $startedAt->format('Y/m'), $startedAt->format('Ymd-His'));
    }
}
