<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Application\SystemBackup\View;

use App\Library\Application\SystemBackup\View\ViewSystemBackupRequest;
use App\Library\Application\SystemBackup\View\ViewSystemBackupService;
use App\Library\Domain\Model\SystemBackup\SystemBackupId;
use App\Library\Domain\Model\SystemBackup\SystemBackupNotFoundException;
use App\Library\Infrastructure\Persistence\InMemory\Repository\InMemorySystemBackupRepository;
use App\Security\Application\UnauthorizedActionException;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Library\Application\SystemBackup\SystemBackupAuthorizerMother;
use App\Tests\Unit\Library\Domain\Model\SystemBackup\SystemBackupMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use PHPUnit\Framework\TestCase;

class ViewSystemBackupServiceTest extends TestCase
{
    private InMemorySystemBackupRepository $repository;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();

        $this->repository = new InMemorySystemBackupRepository();
    }

    public function testSuperAdminCanView(): void
    {
        $systemBackup = SystemBackupMother::completed(new \DateTimeImmutable('2026-11-30 04:30:00'));
        $this->repository->add($systemBackup);

        $response = $this->createSUT()(new ViewSystemBackupRequest($systemBackup->id()), UserMother::superAdminUser());

        $this->assertSame($systemBackup, $response->systemBackup);
    }

    public function testAdminCannotView(): void
    {
        $systemBackup = SystemBackupMother::completed(new \DateTimeImmutable('2026-11-30 04:30:00'));
        $this->repository->add($systemBackup);

        $this->expectException(UnauthorizedActionException::class);

        $this->createSUT()(new ViewSystemBackupRequest($systemBackup->id()), UserMother::adminUser());
    }

    public function testUnknownBackupIsNotFound(): void
    {
        $this->expectException(SystemBackupNotFoundException::class);

        $this->createSUT()(new ViewSystemBackupRequest(SystemBackupId::generate()), UserMother::superAdminUser());
    }

    private function createSUT(): ViewSystemBackupService
    {
        return new ViewSystemBackupService($this->repository, SystemBackupAuthorizerMother::create());
    }
}
