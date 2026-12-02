<?php

declare(strict_types=1);

namespace App\Library\Domain\Model\SystemBackup;

interface BackupSourceFiles
{
    /**
     * @return iterable<BackupSourceFile>
     */
    public function files(): iterable;

    /**
     * @return list<string>
     */
    public function unreadable(): array;

    public function exists(string $path): bool;

    public function isExcluded(string $path): bool;

    public function write(string $path, string $localPath): void;
}
