<?php

declare(strict_types=1);

namespace App\Library\Domain\Model\SystemBackup;

use Symfony\Component\DependencyInjection\Attribute\Exclude;

#[Exclude]
class SystemBackupFile
{
    public const int MAX_PATH_BYTES = 1024;

    public function __construct(
        private readonly string $path,
        private int|string $size,
        private \DateTimeImmutable $modifiedAt,
        private \DateTimeImmutable $backedUpAt,
        private ?\DateTimeImmutable $removedAt = null,
    ) {}

    public function path(): string
    {
        return $this->path;
    }

    public function size(): int
    {
        return (int) $this->size;
    }

    public function modifiedAt(): \DateTimeImmutable
    {
        return $this->modifiedAt;
    }

    public function backedUpAt(): \DateTimeImmutable
    {
        return $this->backedUpAt;
    }

    public function removedAt(): ?\DateTimeImmutable
    {
        return $this->removedAt;
    }

    public function isRemoved(): bool
    {
        return null !== $this->removedAt;
    }

    public function needsCopy(BackupSourceFile $file): bool
    {
        return $this->size() !== $file->size
            || $this->modifiedAt->getTimestamp() !== $file->modifiedAt->getTimestamp()
            || null !== $this->removedAt;
    }

    public function refresh(BackupSourceFile $file, \DateTimeImmutable $at): void
    {
        $this->size = $file->size;
        $this->modifiedAt = $file->modifiedAt;
        $this->backedUpAt = $at;
        $this->removedAt = null;
    }

    public function markRemoved(\DateTimeImmutable $at): void
    {
        if (null !== $this->removedAt) {
            return;
        }

        $this->removedAt = $at;
    }
}
