<?php

declare(strict_types=1);

namespace App\Library\Domain\Model\SystemBackup;

interface SystemBackupFileRepository
{
    public function save(SystemBackupFile $file): void;

    public function remove(SystemBackupFile $file): void;

    /**
     * @param list<string> $paths
     *
     * @return array<string, SystemBackupFile>
     */
    public function findByPaths(array $paths): array;

    /**
     * @return list<SystemBackupFile>
     */
    public function findNotRemoved(int $limit, string $afterPath = ''): array;

    /**
     * @return list<SystemBackupFile>
     */
    public function findRemovedBefore(\DateTimeImmutable $limit, int $batch): array;
}
