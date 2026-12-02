<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\Persistence\Doctrine\Repository;

use App\Library\Domain\Model\SystemBackup\SystemBackupFileRepository;
use App\Library\Infrastructure\Persistence\Doctrine\Repository\DoctrineSystemBackupFileRepository;
use App\Tests\Unit\Library\Domain\Model\SystemBackup\SystemBackupFileMother;
use App\Tests\Unit\Library\Domain\Model\SystemBackup\SystemBackupFileRepositoryTest;
use Doctrine\ORM\EntityManagerInterface;

class DoctrineSystemBackupFileRepositoryTest extends SystemBackupFileRepositoryTest
{
    protected function createSUT(): SystemBackupFileRepository
    {
        $manager = $this->getContainer()->get(EntityManagerInterface::class);

        return new DoctrineSystemBackupFileRepository($manager);
    }

    public function testRowsReadFromTheDatabaseKeepTheirSizeAndRemovalMark(): void
    {
        $manager = $this->getContainer()->get(EntityManagerInterface::class);
        $repository = new DoctrineSystemBackupFileRepository($manager);
        $repository->save(SystemBackupFileMother::forPath('var/uploads/big.pdf', 5_000_000_000, new \DateTimeImmutable('2026-11-01 10:00:00')));
        $manager->clear();

        $file = $repository->findByPaths(['var/uploads/big.pdf'])['var/uploads/big.pdf'] ?? null;

        $this->assertNotNull($file);
        $this->assertSame(5_000_000_000, $file->size());
        $this->assertFalse($file->needsCopy(SystemBackupFileMother::sourceFile('var/uploads/big.pdf', 5_000_000_000, new \DateTimeImmutable('2026-11-01 10:00:00'))));
        $this->assertFalse($file->isRemoved());
    }
}
