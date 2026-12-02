<?php

declare(strict_types=1);

namespace App\Library\Domain\Model\SystemBackup;

interface DatabaseDumper
{
    public function dump(string $targetPath): void;
}
