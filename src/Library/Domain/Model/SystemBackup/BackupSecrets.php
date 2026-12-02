<?php

declare(strict_types=1);

namespace App\Library\Domain\Model\SystemBackup;

interface BackupSecrets
{
    public function writeTo(string $targetPath): void;
}
