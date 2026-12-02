<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\Persistence\InMemory\Repository;

use App\Library\Domain\Model\SystemBackup\SystemBackupRepository;
use App\Library\Infrastructure\Persistence\InMemory\Repository\InMemorySystemBackupRepository;
use App\Tests\Unit\Library\Domain\Model\SystemBackup\SystemBackupRepositoryTest;

class InMemorySystemBackupRepositoryTest extends SystemBackupRepositoryTest
{
    protected function createSUT(): SystemBackupRepository
    {
        return new InMemorySystemBackupRepository();
    }
}
