<?php

declare(strict_types=1);

namespace App\Library\Domain\Model\SystemBackup;

final readonly class BackupSourceFile
{
    public function __construct(
        public string $path,
        public string $absolutePath,
        public int $size,
        public \DateTimeImmutable $modifiedAt,
    ) {}
}
