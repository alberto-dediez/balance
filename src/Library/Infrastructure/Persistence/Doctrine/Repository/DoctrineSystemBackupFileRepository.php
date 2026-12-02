<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Persistence\Doctrine\Repository;

use App\Library\Domain\Model\SystemBackup\SystemBackupFile;
use App\Library\Domain\Model\SystemBackup\SystemBackupFileRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\When;

#[When(env: 'dev')]
#[When(env: 'prod')]
class DoctrineSystemBackupFileRepository implements SystemBackupFileRepository
{
    public function __construct(private readonly EntityManagerInterface $manager) {}

    public function save(SystemBackupFile $file): void
    {
        $this->manager->persist($file);
        $this->manager->flush();
    }

    public function remove(SystemBackupFile $file): void
    {
        $this->manager->remove($file);
        $this->manager->flush();
    }

    /**
     * @param list<string> $paths
     *
     * @return array<string, SystemBackupFile>
     */
    public function findByPaths(array $paths): array
    {
        if ([] === $paths) {
            return [];
        }

        /** @var list<SystemBackupFile> $files */
        $files = $this->manager->createQueryBuilder()
            ->select('f')
            ->from(SystemBackupFile::class, 'f')
            ->where('f.path IN (:paths)')
            ->setParameter('paths', $paths)
            ->getQuery()
            ->getResult()
        ;

        $indexed = [];

        foreach ($files as $file) {
            $indexed[$file->path()] = $file;
        }

        return $indexed;
    }

    /**
     * @return list<SystemBackupFile>
     */
    public function findNotRemoved(int $limit, string $afterPath = ''): array
    {
        return (array) $this->manager->createQueryBuilder()
            ->select('f')
            ->from(SystemBackupFile::class, 'f')
            ->where('f.removedAt IS NULL')
            ->andWhere('f.path > :afterPath')
            ->setParameter('afterPath', $afterPath)
            ->orderBy('f.path', 'ASC')
            ->setMaxResults(max(1, $limit))
            ->getQuery()
            ->getResult()
        ;
    }

    /**
     * @return list<SystemBackupFile>
     */
    public function findRemovedBefore(\DateTimeImmutable $limit, int $batch): array
    {
        return (array) $this->manager->createQueryBuilder()
            ->select('f')
            ->from(SystemBackupFile::class, 'f')
            ->where('f.removedAt IS NOT NULL')
            ->andWhere('f.removedAt <= :limit')
            ->setParameter('limit', $limit)
            ->orderBy('f.removedAt', 'ASC')
            ->addOrderBy('f.path', 'ASC')
            ->setMaxResults(max(1, $batch))
            ->getQuery()
            ->getResult()
        ;
    }
}
