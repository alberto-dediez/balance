<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain\Model\SystemBackup;

use App\Library\Domain\Model\SystemBackup\SystemBackupFilter;
use App\Library\Domain\Model\SystemBackup\SystemBackupRepository;
use App\Library\Domain\Model\SystemBackup\SystemBackupStatus;
use PHPUnit\Framework\TestCase;

abstract class SystemBackupRepositoryTest extends TestCase
{
    public function testAddAndFind(): void
    {
        $repository = $this->createSUT();
        $systemBackup = SystemBackupMother::completed(new \DateTimeImmutable('2026-11-30 04:30:00'));

        $this->assertNull($repository->find($systemBackup->id()));

        $repository->add($systemBackup);

        $this->assertSame($systemBackup, $repository->find($systemBackup->id()));
    }

    public function testFindByFilterSortsByStartDescendingByDefault(): void
    {
        $repository = $this->createSUT();
        $old = SystemBackupMother::completed(new \DateTimeImmutable('2026-11-28 04:30:00'));
        $new = SystemBackupMother::failed(new \DateTimeImmutable('2026-11-30 04:30:00'));
        $middle = SystemBackupMother::running(new \DateTimeImmutable('2026-11-29 04:30:00'));
        $repository->add($old);
        $repository->add($new);
        $repository->add($middle);

        $this->assertSame([$new, $middle, $old], $repository->findByFilter(new SystemBackupFilter()));
        $this->assertSame(3, $repository->totalResultsByFilter(new SystemBackupFilter()));

        $filter = new SystemBackupFilter(limit: 2);
        $filter->page = 1;

        $this->assertSame([$old], $repository->findByFilter($filter));
    }

    public function testFindByFilterByStatus(): void
    {
        $repository = $this->createSUT();
        $completed = SystemBackupMother::completed(new \DateTimeImmutable('2026-11-28 04:30:00'));
        $repository->add($completed);
        $repository->add(SystemBackupMother::failed(new \DateTimeImmutable('2026-11-29 04:30:00')));

        $filter = new SystemBackupFilter(status: SystemBackupStatus::Completed);

        $this->assertSame([$completed], $repository->findByFilter($filter));
        $this->assertSame(1, $repository->totalResultsByFilter($filter));
    }

    public function testFindWithDump(): void
    {
        $repository = $this->createSUT();
        $second = SystemBackupMother::completed(new \DateTimeImmutable('2026-11-29 04:30:00'), SystemBackupStatus::CompletedWithErrors);
        $first = SystemBackupMother::completed(new \DateTimeImmutable('2026-11-28 04:30:00'));
        $repository->add($second);
        $repository->add($first);
        $repository->add(SystemBackupMother::purged(new \DateTimeImmutable('2026-11-01 04:30:00')));
        $repository->add(SystemBackupMother::failed(new \DateTimeImmutable('2026-11-30 04:30:00')));
        $repository->add(SystemBackupMother::running(new \DateTimeImmutable('2026-11-30 05:30:00')));

        $this->assertSame([$first, $second], $repository->findWithDump());
    }

    public function testFindSuccessfulStartedBetweenIncludesPurged(): void
    {
        $repository = $this->createSUT();
        $purged = SystemBackupMother::purged(new \DateTimeImmutable('2026-11-01 04:30:00'));
        $completed = SystemBackupMother::completed(new \DateTimeImmutable('2026-11-02 04:30:00'));
        $repository->add($completed);
        $repository->add($purged);
        $repository->add(SystemBackupMother::failed(new \DateTimeImmutable('2026-11-03 04:30:00')));
        $repository->add(SystemBackupMother::completed(new \DateTimeImmutable('2026-10-31 04:30:00')));

        $this->assertSame(
            [$purged, $completed],
            $repository->findSuccessfulStartedBetween(new \DateTimeImmutable('2026-11-01 00:00:00'), new \DateTimeImmutable('2026-11-30 04:30:00')),
        );
    }

    public function testFindLatestSuccessful(): void
    {
        $repository = $this->createSUT();

        $this->assertNull($repository->findLatestSuccessful());

        $latest = SystemBackupMother::completed(new \DateTimeImmutable('2026-11-29 04:30:00'));
        $repository->add(SystemBackupMother::completed(new \DateTimeImmutable('2026-11-28 04:30:00')));
        $repository->add($latest);
        $repository->add(SystemBackupMother::failed(new \DateTimeImmutable('2026-11-30 04:30:00')));

        $this->assertSame($latest, $repository->findLatestSuccessful());
    }

    abstract protected function createSUT(): SystemBackupRepository;
}
