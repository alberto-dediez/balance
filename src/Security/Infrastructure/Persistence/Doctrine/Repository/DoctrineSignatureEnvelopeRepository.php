<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Persistence\Doctrine\Repository;

use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeFilter;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeId;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepository;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeStatus;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\When;

#[AsAlias(id: 'repository.signature_envelope', public: true)]
#[When(env: 'dev')]
#[When(env: 'prod')]
class DoctrineSignatureEnvelopeRepository implements SignatureEnvelopeRepository
{
    public function __construct(private readonly EntityManagerInterface $manager) {}

    public function add(SignatureEnvelope $signatureEnvelope): void
    {
        $this->manager->persist($signatureEnvelope);
        $this->manager->flush();
    }

    public function find(SignatureEnvelopeId $signatureEnvelopeId): ?SignatureEnvelope
    {
        $qb = $this->manager->createQueryBuilder();

        return $qb->select('se')
            ->from(SignatureEnvelope::class, 'se')
            ->where(
                $qb->expr()->eq('se.id', ':id'),
            )
            ->setParameter('id', (string) $signatureEnvelopeId)
            ->getQuery()
            ->getOneOrNullResult()
        ;
    }

    public function findByToken(string $tokenHash): ?SignatureEnvelope
    {
        $qb = $this->manager->createQueryBuilder();

        return $qb->select('se')
            ->from(SignatureEnvelope::class, 'se')
            ->innerJoin('se.signers', 's')
            ->where(
                $qb->expr()->eq('s.tokenHash', ':hash'),
            )
            ->setParameter('hash', $tokenHash)
            ->getQuery()
            ->getOneOrNullResult()
        ;
    }

    public function findByDownloadToken(string $tokenHash): ?SignatureEnvelope
    {
        $qb = $this->manager->createQueryBuilder();

        return $qb->select('se')
            ->from(SignatureEnvelope::class, 'se')
            ->innerJoin('se.signers', 's')
            ->where(
                $qb->expr()->eq('s.downloadTokenHash', ':hash'),
            )
            ->setParameter('hash', $tokenHash)
            ->getQuery()
            ->getOneOrNullResult()
        ;
    }

    /** @return array<SignatureEnvelope> */
    public function findByFilter(SignatureEnvelopeFilter $filter): array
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

    public function totalResultsByFilter(SignatureEnvelopeFilter $filter): int
    {
        return (int) $this->createQueryBuilderFromFilter($filter)
            ->select('COUNT(DISTINCT se)')
            ->resetDQLPart('orderBy')
            ->getQuery()
            ->getSingleScalarResult()
        ;
    }

    /** @return array<SignatureEnvelope> */
    public function findExpired(\DateTimeImmutable $now): array
    {
        $qb = $this->manager->createQueryBuilder();

        return (array) $qb->select('se')
            ->from(SignatureEnvelope::class, 'se')
            ->where(
                $qb->expr()->in('se.status', ':statuses'),
            )
            ->andWhere(
                $qb->expr()->lt('se.expiresAt', ':now'),
            )
            ->setParameter('statuses', [
                SignatureEnvelopeStatus::Pending->value,
                SignatureEnvelopeStatus::Viewed->value,
                SignatureEnvelopeStatus::PartiallySigned->value,
            ])
            ->setParameter('now', $now)
            ->getQuery()
            ->getResult()
        ;
    }

    private function createQueryBuilderFromFilter(SignatureEnvelopeFilter $filter): QueryBuilder
    {
        $qb = $this->manager->createQueryBuilder();

        $qb->select('se')
            ->from(SignatureEnvelope::class, 'se')
        ;

        if (null !== $filter->accountId) {
            $qb
                ->andWhere(
                    $qb->expr()->eq('se.accountId', ':accountId'),
                )
                ->setParameter('accountId', (string) $filter->accountId)
            ;
        }

        if (null !== $filter->status) {
            $qb
                ->andWhere(
                    $qb->expr()->eq('se.status', ':status'),
                )
                ->setParameter('status', $filter->status->value)
            ;
        }

        $way = 'ASC' === $filter->orderWay ? 'ASC' : 'DESC';

        match ($filter->orderBy) {
            'expiresAt' => $qb->orderBy('se.expiresAt', $way),
            'status' => $qb->orderBy('se.status', $way),
            default => $qb->orderBy('se.registeredAt', $way),
        };

        return $qb;
    }
}
