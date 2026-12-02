<?php

declare(strict_types=1);

namespace App\Library\Application\SystemBackup;

use App\Library\Domain\Model\SystemBackup\SystemBackup;

class SystemBackupRetentionPolicy
{
    public function __construct(
        private readonly int $retentionDays,
        private readonly int $monthlyRetentionMonths,
    ) {}

    /**
     * @param list<SystemBackup> $withDump
     * @param list<SystemBackup> $successfulHistory
     *
     * @return list<SystemBackup>
     */
    public function purgeable(array $withDump, array $successfulHistory, \DateTimeImmutable $now): array
    {
        $dailyLimit = $now->modify(sprintf('-%d days', max(0, $this->retentionDays)));
        $monthlyLimit = $now->modify(sprintf('-%d months', max(0, $this->monthlyRetentionMonths)));
        $firstOfMonth = $this->firstOfEachMonth([...$successfulHistory, ...$withDump]);
        $latest = $this->latest([...$successfulHistory, ...$withDump]);

        return array_values(array_filter(
            $withDump,
            static fn(SystemBackup $systemBackup): bool => !(
                $systemBackup->startedAt() > $dailyLimit
                || (isset($firstOfMonth[(string) $systemBackup->id()]) && $systemBackup->startedAt() > $monthlyLimit)
                || (null !== $latest && (string) $latest->id() === (string) $systemBackup->id())
            ),
        ));
    }

    /**
     * @param list<SystemBackup> $systemBackups
     *
     * @return array<string, true>
     */
    private function firstOfEachMonth(array $systemBackups): array
    {
        $firsts = [];

        foreach ($systemBackups as $systemBackup) {
            if (!$systemBackup->isSuccessful() || null === $systemBackup->dumpPath()) {
                continue;
            }

            $month = $systemBackup->startedAt()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m');

            if (!isset($firsts[$month]) || $systemBackup->startedAt() < $firsts[$month]->startedAt()) {
                $firsts[$month] = $systemBackup;
            }
        }

        $ids = [];

        foreach ($firsts as $systemBackup) {
            $ids[(string) $systemBackup->id()] = true;
        }

        return $ids;
    }

    /**
     * @param list<SystemBackup> $systemBackups
     */
    private function latest(array $systemBackups): ?SystemBackup
    {
        $latest = null;

        foreach ($systemBackups as $systemBackup) {
            if (!$systemBackup->isSuccessful() || null === $systemBackup->dumpPath()) {
                continue;
            }

            if (null === $latest || $systemBackup->startedAt() > $latest->startedAt()) {
                $latest = $systemBackup;
            }
        }

        return $latest;
    }
}
