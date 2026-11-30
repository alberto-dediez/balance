<?php

declare(strict_types=1);

namespace App\Library\Domain\Model\SystemBackup;

interface SystemBackupRepository
{
    public function add(SystemBackup $systemBackup): void;

    public function find(SystemBackupId $systemBackupId): ?SystemBackup;

    /** @return list<SystemBackup> */
    public function findByFilter(SystemBackupFilter $filter): array;

    public function totalResultsByFilter(SystemBackupFilter $filter): int;

    /** @return list<SystemBackup> */
    public function findWithDump(): array;

    /** @return list<SystemBackup> */
    public function findSuccessfulStartedBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): array;

    public function findLatestSuccessful(): ?SystemBackup;
}
