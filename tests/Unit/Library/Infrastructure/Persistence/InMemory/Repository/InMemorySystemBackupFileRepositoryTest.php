<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\Persistence\InMemory\Repository;

use App\Library\Domain\Model\SystemBackup\SystemBackupFileRepository;
use App\Library\Infrastructure\Persistence\InMemory\Repository\InMemorySystemBackupFileRepository;
use App\Tests\Unit\Library\Domain\Model\SystemBackup\SystemBackupFileRepositoryTest;

class InMemorySystemBackupFileRepositoryTest extends SystemBackupFileRepositoryTest
{
    protected function createSUT(): SystemBackupFileRepository
    {
        return new InMemorySystemBackupFileRepository();
    }
}
