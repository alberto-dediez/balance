<?php

declare(strict_types=1);

namespace App\Library\Domain\Model\SystemBackup;

interface BackupCipher
{
    public function encrypt(string $sourcePath, string $targetPath): void;

    public function decrypt(string $sourcePath, string $targetPath): void;
}
