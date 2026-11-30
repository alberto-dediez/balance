<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Application\SystemBackup;

use App\Library\Application\SystemBackup\SystemBackupRetentionPolicy;
use App\Library\Domain\Model\SystemBackup\SystemBackup;
use App\Tests\Unit\Library\Domain\Model\SystemBackup\SystemBackupMother;
use PHPUnit\Framework\TestCase;

class SystemBackupRetentionPolicyTest extends TestCase
{
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2026-11-30 04:30:00', new \DateTimeZone('UTC'));
    }

    public function testExampleOfTheConceptualModel(): void
    {
        $backups = [];

        for ($day = new \DateTimeImmutable('2026-08-01 04:30:00', new \DateTimeZone('UTC')); $day <= $this->now; $day = $day->modify('+1 day')) {
            $backups[$day->format('Y-m-d')] = SystemBackupMother::completed($day);
        }

        $kept = $this->kept(array_values($backups), array_values($backups));

        $expected = ['2026-09-01', '2026-10-01', '2026-11-01'];

        for ($day = new \DateTimeImmutable('2026-11-17'); $day <= new \DateTimeImmutable('2026-11-30'); $day = $day->modify('+1 day')) {
            $expected[] = $day->format('Y-m-d');
        }

        $this->assertSame($expected, $kept);
    }

    public function testTheLatestSuccessfulIsNeverPurged(): void
    {
        $latest = SystemBackupMother::completed($this->now->modify('-6 months'));
        $older = SystemBackupMother::completed($this->now->modify('-7 months'));

        $purgeable = $this->policy()->purgeable([$older, $latest], [], $this->now);

        $this->assertSame([$older], $purgeable);
    }

    public function testFirstSuccessfulOfAMonthWhoseFirstDayFailed(): void
    {
        $failed = SystemBackupMother::failed(new \DateTimeImmutable('2026-10-01 04:30:00', new \DateTimeZone('UTC')));
        $second = SystemBackupMother::completed(new \DateTimeImmutable('2026-10-02 04:30:00', new \DateTimeZone('UTC')));
        $third = SystemBackupMother::completed(new \DateTimeImmutable('2026-10-03 04:30:00', new \DateTimeZone('UTC')));
        $latest = SystemBackupMother::completed($this->now);

        $purgeable = $this->policy()->purgeable([$second, $third, $latest], [$failed, $second, $third, $latest], $this->now);

        $this->assertSame([$third], $purgeable);
    }

    public function testExactlyTheDailyLimitIsPurged(): void
    {
        $exact = SystemBackupMother::completed(new \DateTimeImmutable('2026-11-16 04:30:00', new \DateTimeZone('UTC')));
        $oneSecondLess = SystemBackupMother::completed(new \DateTimeImmutable('2026-11-16 04:30:01', new \DateTimeZone('UTC')));
        $first = SystemBackupMother::completed(new \DateTimeImmutable('2026-11-01 04:30:00', new \DateTimeZone('UTC')));
        $latest = SystemBackupMother::completed($this->now);
        $all = [$first, $exact, $oneSecondLess, $latest];

        $this->assertSame([$exact], $this->policy()->purgeable($all, $all, $this->now));
    }

    public function testExactlyTheMonthlyLimitIsPurged(): void
    {
        $now = new \DateTimeImmutable('2026-11-01 04:30:00', new \DateTimeZone('UTC'));
        $exact = SystemBackupMother::completed(new \DateTimeImmutable('2026-08-01 04:30:00', new \DateTimeZone('UTC')));
        $oneSecondLess = SystemBackupMother::completed(new \DateTimeImmutable('2026-09-01 04:30:01', new \DateTimeZone('UTC')));
        $latest = SystemBackupMother::completed($now);
        $all = [$exact, $oneSecondLess, $latest];

        $this->assertSame([$exact], $this->policy()->purgeable($all, $all, $now));

        $justInside = SystemBackupMother::completed(new \DateTimeImmutable('2026-08-01 04:30:01', new \DateTimeZone('UTC')));
        $all = [$justInside, $latest];

        $this->assertSame([], $this->policy()->purgeable($all, $all, $now));
    }

    public function testFailedBackupsAreNeverFirstOfTheMonth(): void
    {
        $failed = SystemBackupMother::failed(new \DateTimeImmutable('2026-10-01 01:00:00', new \DateTimeZone('UTC')));
        $first = SystemBackupMother::completed(new \DateTimeImmutable('2026-10-05 04:30:00', new \DateTimeZone('UTC')));
        $latest = SystemBackupMother::completed($this->now);

        $this->assertSame([], $this->policy()->purgeable([$first, $latest], [$failed, $first, $latest], $this->now));
    }

    public function testFirstOfTheMonthStaysAfterOthersArePurged(): void
    {
        $first = SystemBackupMother::purged(new \DateTimeImmutable('2026-10-01 04:30:00', new \DateTimeZone('UTC')));
        $second = SystemBackupMother::completed(new \DateTimeImmutable('2026-10-02 04:30:00', new \DateTimeZone('UTC')));
        $latest = SystemBackupMother::completed($this->now);

        $this->assertSame([$second], $this->policy()->purgeable([$second, $latest], [$first, $second, $latest], $this->now));
    }

    private function policy(): SystemBackupRetentionPolicy
    {
        return new SystemBackupRetentionPolicy(14, 3);
    }

    /**
     * @param list<SystemBackup> $withDump
     * @param list<SystemBackup> $history
     *
     * @return list<string>
     */
    private function kept(array $withDump, array $history): array
    {
        $purgeable = $this->policy()->purgeable($withDump, $history, $this->now);

        $kept = array_filter($withDump, static fn(SystemBackup $backup): bool => !in_array($backup, $purgeable, true));

        return array_values(array_map(static fn(SystemBackup $backup): string => $backup->startedAt()->format('Y-m-d'), $kept));
    }
}
