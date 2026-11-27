<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Infrastructure\Persistence\Doctrine\Repository;

use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepository;
use App\Security\Infrastructure\Persistence\Doctrine\Repository\DoctrineSignatureEnvelopeRepository;
use App\Tests\Unit\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepositoryTest;
use Doctrine\ORM\EntityManagerInterface;

class DoctrineSignatureEnvelopeRepositoryTest extends SignatureEnvelopeRepositoryTest
{
    protected function createSUT(): SignatureEnvelopeRepository
    {
        return new DoctrineSignatureEnvelopeRepository($this->manager());
    }

    protected function refresh(): void
    {
        $this->manager()->clear();
    }

    private function manager(): EntityManagerInterface
    {
        return $this->getContainer()->get(EntityManagerInterface::class);
    }
}
