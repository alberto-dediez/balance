<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Application\SystemBackup\List;

use App\Library\Application\SystemBackup\List\ListSystemBackupsRequest;
use App\Library\Application\SystemBackup\List\ListSystemBackupsService;
use App\Library\Domain\Model\SystemBackup\SystemBackupStatus;
use App\Library\Infrastructure\Persistence\InMemory\Repository\InMemorySystemBackupRepository;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Domain\Model\User\User;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Library\Application\SystemBackup\SystemBackupAuthorizerMother;
use App\Tests\Unit\Library\Domain\Model\SystemBackup\SystemBackupMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Shared\Domain\Event\SpyDomainEventSubscriber;
use PHPUnit\Framework\TestCase;

class ListSystemBackupsServiceTest extends TestCase
{
    private InMemorySystemBackupRepository $repository;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();

        $this->repository = new InMemorySystemBackupRepository();
    }

    public function testSuperAdminCanList(): void
    {
        $old = SystemBackupMother::completed(new \DateTimeImmutable('2026-11-28 04:30:00'));
        $new = SystemBackupMother::failed(new \DateTimeImmutable('2026-11-30 04:30:00'));
        $this->repository->add($old);
        $this->repository->add($new);
        $spySubscriber = new SpyDomainEventSubscriber();

        $response = $this->createSUT()(new ListSystemBackupsRequest(), UserMother::superAdminUser());

        $this->assertSame([$new, $old], $response->systemBackups);
        $this->assertSame(2, $response->totalResults);
        $this->assertTrue($response->enabled);
        $this->assertSame([], $spySubscriber->events());
    }

    public function testReportsWhenTheBackupIsDisabled(): void
    {
        $response = $this->createSUT(enabled: false)(new ListSystemBackupsRequest(), UserMother::superAdminUser());

        $this->assertFalse($response->enabled);
    }

    public function testFilterByStatus(): void
    {
        $failed = SystemBackupMother::failed(new \DateTimeImmutable('2026-11-30 04:30:00'));
        $this->repository->add(SystemBackupMother::completed(new \DateTimeImmutable('2026-11-28 04:30:00')));
        $this->repository->add($failed);

        $response = $this->createSUT()(new ListSystemBackupsRequest(status: SystemBackupStatus::Failed), UserMother::superAdminUser());

        $this->assertSame([$failed], $response->systemBackups);
        $this->assertSame(1, $response->totalResults);
    }

    public function testOrderByStatus(): void
    {
        $completed = SystemBackupMother::completed(new \DateTimeImmutable('2026-11-28 04:30:00'));
        $failed = SystemBackupMother::failed(new \DateTimeImmutable('2026-11-30 04:30:00'));
        $this->repository->add($failed);
        $this->repository->add($completed);

        $request = new ListSystemBackupsRequest();
        $request->orderBy = 'status';
        $request->orderWay = 'ASC';

        $response = $this->createSUT()($request, UserMother::superAdminUser());

        $this->assertSame([$completed, $failed], $response->systemBackups);
    }

    /**
     * @return array<string, array{0: User}>
     */
    public static function nonSuperAdminUsers(): array
    {
        return [
            'admin' => [UserMother::adminUser()],
            'owner' => [UserMother::ownerUser()],
            'user' => [UserMother::registeredUser()],
        ];
    }

    /**
     * @dataProvider nonSuperAdminUsers
     */
    public function testOthersCannotList(User $user): void
    {
        $spySubscriber = new SpyDomainEventSubscriber();

        try {
            $this->createSUT()(new ListSystemBackupsRequest(), $user);
            $this->fail('Only a super admin can list the system backups');
        } catch (UnauthorizedActionException) {
            $this->assertSame([], $spySubscriber->events());
        }
    }

    private function createSUT(bool $enabled = true): ListSystemBackupsService
    {
        return new ListSystemBackupsService($this->repository, SystemBackupAuthorizerMother::create(), $enabled);
    }
}
