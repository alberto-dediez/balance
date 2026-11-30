<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Persistence\InMemory\Repository;

use App\Library\Domain\Model\SystemBackup\SystemBackupFile;
use App\Library\Domain\Model\SystemBackup\SystemBackupFileRepository;
use Symfony\Component\DependencyInjection\Attribute\When;

#[When(env: 'test')]
class InMemorySystemBackupFileRepository implements SystemBackupFileRepository
{
    /** @var array<string, SystemBackupFile> */
    private array $files = [];

    public function save(SystemBackupFile $file): void
    {
        $this->files[$file->path()] = $file;
    }

    public function remove(SystemBackupFile $file): void
    {
        unset($this->files[$file->path()]);
    }

    /**
     * @param list<string> $paths
     *
     * @return array<string, SystemBackupFile>
     */
    public function findByPaths(array $paths): array
    {
        $found = [];

        foreach ($paths as $path) {
            if (isset($this->files[$path])) {
                $found[$path] = $this->files[$path];
            }
        }

        return $found;
    }

    /**
     * @return list<SystemBackupFile>
     */
    public function findNotRemoved(int $limit, string $afterPath = ''): array
    {
        $files = array_values(array_filter(
            $this->files,
            static fn(SystemBackupFile $file): bool => !$file->isRemoved() && strcmp($file->path(), $afterPath) > 0,
        ));

        usort($files, static fn(SystemBackupFile $a, SystemBackupFile $b): int => strcmp($a->path(), $b->path()));

        return array_slice($files, 0, max(1, $limit));
    }

    /**
     * @return list<SystemBackupFile>
     */
    public function findRemovedBefore(\DateTimeImmutable $limit, int $batch): array
    {
        $files = array_values(array_filter(
            $this->files,
            static fn(SystemBackupFile $file): bool => null !== $file->removedAt() && $file->removedAt() <= $limit,
        ));

        usort(
            $files,
            static fn(SystemBackupFile $a, SystemBackupFile $b): int => ($a->removedAt() <=> $b->removedAt()) ?: strcmp($a->path(), $b->path()),
        );

        return array_slice($files, 0, max(1, $batch));
    }
}
