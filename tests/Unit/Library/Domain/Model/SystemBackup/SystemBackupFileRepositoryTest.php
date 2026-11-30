<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain\Model\SystemBackup;

use App\Library\Domain\Model\SystemBackup\SystemBackupFile;
use App\Library\Domain\Model\SystemBackup\SystemBackupFileRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

abstract class SystemBackupFileRepositoryTest extends KernelTestCase
{
    public function testSaveFindAndRemove(): void
    {
        $repository = $this->createSUT();
        $file = SystemBackupFileMother::forPath('var/uploads/signatures/1/signed.pdf', 123);

        $repository->save($file);

        $found = $repository->findByPaths(['var/uploads/signatures/1/signed.pdf', 'var/uploads/missing.pdf']);

        $this->assertSame(['var/uploads/signatures/1/signed.pdf'], array_keys($found));
        $this->assertSame(123, $found['var/uploads/signatures/1/signed.pdf']->size());

        $repository->remove($file);

        $this->assertSame([], $repository->findByPaths(['var/uploads/signatures/1/signed.pdf']));
        $this->assertSame([], $repository->findByPaths([]));
    }

    public function testPathsThatOnlyDifferInCaseOrAccentsAreDifferentRows(): void
    {
        $repository = $this->createSUT();
        $repository->save(SystemBackupFileMother::forPath('var/uploads/informe.pdf', 1));
        $repository->save(SystemBackupFileMother::forPath('var/uploads/Informe.pdf', 2));
        $repository->save(SystemBackupFileMother::forPath('var/uploads/informé.pdf', 3));

        $found = $repository->findByPaths(['var/uploads/informe.pdf', 'var/uploads/Informe.pdf', 'var/uploads/informé.pdf']);

        $this->assertCount(3, $found);
        $this->assertSame(1, $found['var/uploads/informe.pdf']->size());
        $this->assertSame(2, $found['var/uploads/Informe.pdf']->size());
        $this->assertSame(3, $found['var/uploads/informé.pdf']->size());
        $this->assertSame(['var/uploads/informe.pdf'], array_keys($repository->findByPaths(['var/uploads/informe.pdf'])));
    }

    public function testFindNotRemovedPaginatesByKey(): void
    {
        $repository = $this->createSUT();
        $repository->save(SystemBackupFileMother::forPath('var/uploads/c.pdf'));
        $repository->save(SystemBackupFileMother::forPath('var/uploads/a.pdf'));
        $repository->save(SystemBackupFileMother::removedAt('var/uploads/b.pdf', new \DateTimeImmutable('2026-11-01')));
        $repository->save(SystemBackupFileMother::forPath('var/uploads/d.pdf'));

        $firstPage = $repository->findNotRemoved(2);

        $this->assertSame(['var/uploads/a.pdf', 'var/uploads/c.pdf'], $this->paths($firstPage));

        $secondPage = $repository->findNotRemoved(2, 'var/uploads/c.pdf');

        $this->assertSame(['var/uploads/d.pdf'], $this->paths($secondPage));
        $this->assertSame([], $repository->findNotRemoved(2, 'var/uploads/d.pdf'));
    }

    public function testFindRemovedBefore(): void
    {
        $repository = $this->createSUT();
        $repository->save(SystemBackupFileMother::removedAt('var/uploads/old.pdf', new \DateTimeImmutable('2026-08-01')));
        $repository->save(SystemBackupFileMother::removedAt('var/uploads/limit.pdf', new \DateTimeImmutable('2026-08-30')));
        $repository->save(SystemBackupFileMother::removedAt('var/uploads/recent.pdf', new \DateTimeImmutable('2026-11-01')));
        $repository->save(SystemBackupFileMother::forPath('var/uploads/present.pdf'));

        $this->assertSame(
            ['var/uploads/old.pdf', 'var/uploads/limit.pdf'],
            $this->paths($repository->findRemovedBefore(new \DateTimeImmutable('2026-08-30'), 10)),
        );
        $this->assertSame(
            ['var/uploads/old.pdf'],
            $this->paths($repository->findRemovedBefore(new \DateTimeImmutable('2026-08-30'), 1)),
        );
    }

    /**
     * @param list<SystemBackupFile> $files
     *
     * @return list<string>
     */
    private function paths(array $files): array
    {
        return array_map(static fn(SystemBackupFile $file): string => $file->path(), $files);
    }

    abstract protected function createSUT(): SystemBackupFileRepository;
}
