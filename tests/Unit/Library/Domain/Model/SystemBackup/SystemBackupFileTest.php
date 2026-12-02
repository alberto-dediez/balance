<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain\Model\SystemBackup;

use PHPUnit\Framework\TestCase;

class SystemBackupFileTest extends TestCase
{
    public function testDoesNotNeedCopyWhenNothingChanged(): void
    {
        $file = SystemBackupFileMother::forPath('var/uploads/a.pdf', 10, new \DateTimeImmutable('2026-11-01 10:00:00'));

        $this->assertFalse($file->needsCopy(SystemBackupFileMother::sourceFile('var/uploads/a.pdf', 10, new \DateTimeImmutable('2026-11-01 10:00:00'))));
    }

    public function testComparesTheModificationDateBySeconds(): void
    {
        $file = SystemBackupFileMother::forPath('var/uploads/a.pdf', 10, new \DateTimeImmutable('2026-11-01 10:00:00', new \DateTimeZone('UTC')));

        $this->assertFalse($file->needsCopy(SystemBackupFileMother::sourceFile(
            'var/uploads/a.pdf',
            10,
            new \DateTimeImmutable('2026-11-01 11:00:00', new \DateTimeZone('Europe/Madrid')),
        )));
    }

    public function testNeedsCopyWhenTheSizeChanges(): void
    {
        $file = SystemBackupFileMother::forPath('var/uploads/a.pdf', 10);

        $this->assertTrue($file->needsCopy(SystemBackupFileMother::sourceFile('var/uploads/a.pdf', 11)));
    }

    public function testNeedsCopyWhenTheModificationDateChanges(): void
    {
        $file = SystemBackupFileMother::forPath('var/uploads/a.pdf', 10, new \DateTimeImmutable('2026-11-01 10:00:00'));

        $this->assertTrue($file->needsCopy(SystemBackupFileMother::sourceFile('var/uploads/a.pdf', 10, new \DateTimeImmutable('2026-11-01 10:00:01'))));
    }

    public function testNeedsCopyWhenRemoved(): void
    {
        $file = SystemBackupFileMother::removedAt('var/uploads/a.pdf', new \DateTimeImmutable('2026-11-10'));

        $this->assertTrue($file->isRemoved());
        $this->assertTrue($file->needsCopy(SystemBackupFileMother::sourceFile('var/uploads/a.pdf')));
    }

    public function testRefreshClearsTheRemovalMark(): void
    {
        $file = SystemBackupFileMother::removedAt('var/uploads/a.pdf', new \DateTimeImmutable('2026-11-10'));
        $at = new \DateTimeImmutable('2026-11-12 04:30:00');
        $modifiedAt = new \DateTimeImmutable('2026-11-11 09:00:00');

        $file->refresh(SystemBackupFileMother::sourceFile('var/uploads/a.pdf', 42, $modifiedAt), $at);

        $this->assertFalse($file->isRemoved());
        $this->assertNull($file->removedAt());
        $this->assertSame(42, $file->size());
        $this->assertSame($modifiedAt, $file->modifiedAt());
        $this->assertSame($at, $file->backedUpAt());
    }

    public function testMarkRemovedKeepsTheFirstDate(): void
    {
        $first = new \DateTimeImmutable('2026-11-10');
        $file = SystemBackupFileMother::removedAt('var/uploads/a.pdf', $first);

        $file->markRemoved(new \DateTimeImmutable('2026-11-20'));

        $this->assertSame($first, $file->removedAt());
    }
}
