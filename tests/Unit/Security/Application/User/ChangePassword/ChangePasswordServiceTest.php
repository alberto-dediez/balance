<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\User\ChangePassword;

use App\Security\Application\Impersonation\ImpersonationGuard;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Application\User\ChangePassword\ChangePasswordRequest;
use App\Security\Application\User\ChangePassword\ChangePasswordService;
use App\Security\Domain\Model\User\PasswordChanged;
use App\Security\Infrastructure\Persistence\InMemory\Repository\InMemoryUserRepository;
use App\Security\Infrastructure\Symfony\Security\Md5PasswordHasher;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Security\Application\User\UserAuthorizerMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Shared\Application\CurrentImpersonation\StubCurrentSessionImpersonationProvider;
use App\Tests\Unit\Shared\Domain\Event\SpyDomainEventSubscriber;
use PHPUnit\Framework\TestCase;

class ChangePasswordServiceTest extends TestCase
{
    private SpyDomainEventSubscriber $spySubscriber;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();

        $this->spySubscriber = new SpyDomainEventSubscriber();
    }

    public function testUseCase(): void
    {
        $repository = new InMemoryUserRepository();

        $user = UserMother::random();

        $repository->add($user);

        $sut = $this->createSUT($repository);

        $request = new ChangePasswordRequest(
            userId: $user->id(),
            password: '666',
        );

        $result = $sut($request, $user);

        $this->assertTrue($user->id()->equals($result->userId));

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertNotNull($lastEvent);
        $this->assertTrue($lastEvent instanceof PasswordChanged);
        $this->assertTrue($user->id()->equals($lastEvent->userId()));

        $userPersisted = $repository->find($result->userId);

        $this->assertNotNull($userPersisted);
        $this->assertNotEquals($request->password, $userPersisted->password());
    }

    public function testUnauthorizedAccess(): void
    {
        $this->expectException(UnauthorizedActionException::class);

        $repository = new InMemoryUserRepository();

        $user = UserMother::random();
        $otherUser = UserMother::ownerUser();

        $repository->add($user);

        $sut = $this->createSUT($repository);

        $request = new ChangePasswordRequest(
            userId: $user->id(),
            password: '666',
        );

        $sut($request, $otherUser);
    }

    public function testIsHandle(): void
    {
        $repository = new InMemoryUserRepository();

        $sut = $this->createSUT($repository);

        $user = UserMother::random();

        $result = $sut->isHandled(new ChangePasswordRequest(
            userId: $user->id(),
            password: '333',
        ));

        $this->assertTrue($result);
    }

    public function testDeniedWhileImpersonatingUser(): void
    {
        $repository = new InMemoryUserRepository();
        $user = UserMother::random();
        $repository->add($user);
        $password = $user->password();

        DomainEventPublisher::instance()->reset();
        $this->spySubscriber = new SpyDomainEventSubscriber();

        $sut = $this->createSUT($repository, new StubCurrentSessionImpersonationProvider(impersonatingUser: true));

        try {
            $sut(new ChangePasswordRequest(userId: $user->id(), password: '666'), $user);
            $this->fail('UnauthorizedActionException was not thrown');
        } catch (UnauthorizedActionException) {
        }

        $this->assertSame([], $this->spySubscriber->events());
        $this->assertSame($password, $repository->find($user->id())?->password());
    }

    private function createSUT(
        InMemoryUserRepository $repository,
        StubCurrentSessionImpersonationProvider $sessionImpersonation = new StubCurrentSessionImpersonationProvider(),
    ): ChangePasswordService {
        $passwordHasher = new Md5PasswordHasher();

        $authorizer = UserAuthorizerMother::create();

        return new ChangePasswordService($repository, $passwordHasher, $authorizer, new ImpersonationGuard($sessionImpersonation));
    }
}
