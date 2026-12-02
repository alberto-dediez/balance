<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Persistence\Doctrine\Repository;

use App\Library\Domain\Model\SystemBackup\SystemBackup;
use App\Library\Domain\Model\SystemBackup\SystemBackupFilter;
use App\Library\Domain\Model\SystemBackup\SystemBackupId;
use App\Library\Domain\Model\SystemBackup\SystemBackupRepository;
use App\Library\Domain\Model\SystemBackup\SystemBackupStatus;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\When;

#[When(env: 'dev')]
#[When(env: 'prod')]
class DoctrineSystemBackupRepository implements SystemBackupRepository
{
    public function __construct(private readonly EntityManagerInterface $manager) {}

    public function add(SystemBackup $systemBackup): void
    {
        $this->manager->persist($systemBackup);
        $this->manager->flush();
    }

    public function find(SystemBackupId $systemBackupId): ?SystemBackup
    {
        $qb = $this->createQueryBuilderFromFilter(new SystemBackupFilter());

        return $qb
            ->andWhere($qb->expr()->eq('b.id', ':id'))
            ->setParameter('id', (string) $systemBackupId)
            ->getQuery()
            ->getOneOrNullResult()
        ;
    }

    /** @return list<SystemBackup> */
    public function findByFilter(SystemBackupFilter $filter): array
    {
        $query = $this->createQueryBuilderFromFilter($filter)->getQuery();

        if ($filter->limit > 0) {
            $query
                ->setMaxResults($filter->limit)
                ->setFirstResult($filter->page * $filter->limit)
            ;
        }

        return (array) $query->getResult();
    }

    public function totalResultsByFilter(SystemBackupFilter $filter): int
    {
        return (int) $this->createQueryBuilderFromFilter($filter)
            ->select('COUNT(DISTINCT b)')
            ->resetDQLPart('orderBy')
            ->getQuery()
            ->getSingleScalarResult()
        ;
    }

    /** @return list<SystemBackup> */
    public function findWithDump(): array
    {
        return (array) $this->manager->createQueryBuilder()
            ->select('b')
            ->from(SystemBackup::class, 'b')
            ->where('b.dumpPath IS NOT NULL')
            ->andWhere('b.dumpPurgedAt IS NULL')
            ->orderBy('b.startedAt', 'ASC')
            ->getQuery()
            ->getResult()
        ;
    }

    /** @return list<SystemBackup> */
    public function findSuccessfulStartedBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return (array) $this->manager->createQueryBuilder()
            ->select('b')
            ->from(SystemBackup::class, 'b')
            ->where('b.status IN (:statuses)')
            ->andWhere('b.startedAt >= :from')
            ->andWhere('b.startedAt <= :to')
            ->setParameter('statuses', self::successfulStatuses())
            ->setParameter('from', $from, Types::DATETIME_IMMUTABLE)
            ->setParameter('to', $to, Types::DATETIME_IMMUTABLE)
            ->orderBy('b.startedAt', 'ASC')
            ->getQuery()
            ->getResult()
        ;
    }

    public function findLatestSuccessful(): ?SystemBackup
    {
        return $this->manager->createQueryBuilder()
            ->select('b')
            ->from(SystemBackup::class, 'b')
            ->where('b.status IN (:statuses)')
            ->setParameter('statuses', self::successfulStatuses())
            ->orderBy('b.startedAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult()
        ;
    }

    private function createQueryBuilderFromFilter(SystemBackupFilter $filter): QueryBuilder
    {
        $qb = $this->manager->createQueryBuilder();

        $qb->select('b')
            ->from(SystemBackup::class, 'b')
        ;

        if (null !== $filter->status) {
            $qb
                ->andWhere($qb->expr()->eq('b.status', ':status'))
                ->setParameter('status', $filter->status->value)
            ;
        }

        $way = 'ASC' === $filter->orderWay ? 'ASC' : 'DESC';

        match ($filter->orderBy) {
            'status' => $qb->orderBy('b.status', $way)->addOrderBy('b.startedAt', 'DESC'),
            default => $qb->orderBy('b.startedAt', $way),
        };

        return $qb;
    }

    /**
     * @return list<string>
     */
    private static function successfulStatuses(): array
    {
        return [SystemBackupStatus::Completed->value, SystemBackupStatus::CompletedWithErrors->value];
    }
}
