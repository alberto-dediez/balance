<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Persistence\InMemory\Repository;

use App\Library\Domain\Model\SystemBackup\SystemBackup;
use App\Library\Domain\Model\SystemBackup\SystemBackupFilter;
use App\Library\Domain\Model\SystemBackup\SystemBackupId;
use App\Library\Domain\Model\SystemBackup\SystemBackupRepository;
use Symfony\Component\DependencyInjection\Attribute\When;

#[When(env: 'test')]
class InMemorySystemBackupRepository implements SystemBackupRepository
{
    /** @param array<string, SystemBackup> $systemBackups */
    public function __construct(private array $systemBackups = []) {}

    public function add(SystemBackup $systemBackup): void
    {
        $this->systemBackups[(string) $systemBackup->id()] = $systemBackup;
    }

    public function find(SystemBackupId $systemBackupId): ?SystemBackup
    {
        return $this->systemBackups[(string) $systemBackupId] ?? null;
    }

    /** @return list<SystemBackup> */
    public function findByFilter(SystemBackupFilter $filter): array
    {
        $result = $this->applyFilter($filter);

        if ($filter->limit > 0) {
            $result = array_slice($result, $filter->page * $filter->limit, $filter->limit);
        }

        return $result;
    }

    public function totalResultsByFilter(SystemBackupFilter $filter): int
    {
        return count($this->applyFilter($filter));
    }

    /** @return list<SystemBackup> */
    public function findWithDump(): array
    {
        return $this->sortedByStart(array_filter(
            $this->systemBackups,
            static fn(SystemBackup $systemBackup): bool => $systemBackup->hasDump(),
        ));
    }

    /** @return list<SystemBackup> */
    public function findSuccessfulStartedBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return $this->sortedByStart(array_filter(
            $this->systemBackups,
            static fn(SystemBackup $systemBackup): bool => $systemBackup->isSuccessful()
                && $systemBackup->startedAt() >= $from
                && $systemBackup->startedAt() <= $to,
        ));
    }

    public function findLatestSuccessful(): ?SystemBackup
    {
        $successful = $this->sortedByStart(array_filter(
            $this->systemBackups,
            static fn(SystemBackup $systemBackup): bool => $systemBackup->isSuccessful(),
        ));

        return [] === $successful ? null : $successful[count($successful) - 1];
    }

    /**
     * @param array<SystemBackup> $systemBackups
     *
     * @return list<SystemBackup>
     */
    private function sortedByStart(array $systemBackups): array
    {
        $systemBackups = array_values($systemBackups);

        usort($systemBackups, static fn(SystemBackup $a, SystemBackup $b): int => $a->startedAt() <=> $b->startedAt());

        return $systemBackups;
    }

    /**
     * @return list<SystemBackup>
     */
    private function applyFilter(SystemBackupFilter $filter): array
    {
        $result = array_values(array_filter(
            $this->systemBackups,
            static fn(SystemBackup $systemBackup): bool => null === $filter->status || $systemBackup->status() === $filter->status,
        ));

        $direction = 'ASC' === $filter->orderWay ? 1 : -1;

        usort($result, static fn(SystemBackup $a, SystemBackup $b): int => match ($filter->orderBy) {
            'status' => ($direction * ($a->status()->value <=> $b->status()->value)) ?: $b->startedAt() <=> $a->startedAt(),
            default => $direction * ($a->startedAt() <=> $b->startedAt()),
        });

        return $result;
    }
}
