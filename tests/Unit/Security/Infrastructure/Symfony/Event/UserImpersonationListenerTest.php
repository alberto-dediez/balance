<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Infrastructure\Symfony\Event;

use App\Security\Domain\Model\User\Role;
use App\Security\Infrastructure\Symfony\Event\UserImpersonationEnded;
use App\Security\Infrastructure\Symfony\Event\UserImpersonationListener;
use App\Security\Infrastructure\Symfony\Event\UserImpersonationStarted;
use App\Security\Infrastructure\Symfony\Security\LoggedUser;
use App\Security\Infrastructure\Symfony\Security\SecurityUser;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Shared\Domain\Event\SpyDomainEventSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Http\Event\SwitchUserEvent;

class UserImpersonationListenerTest extends TestCase
{
    private SpyDomainEventSubscriber $spy;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
        $this->spy = new SpyDomainEventSubscriber();
    }

    public function testEnteringPublishesTheStartOfTheImpersonation(): void
    {
        $impersonator = new SecurityUser(UserMother::superAdminUser());
        $impersonated = new SecurityUser(UserMother::fromUsernameAndRole('user', Role::User));

        $originalToken = $this->tokenFor($impersonator);
        $switchToken = new SwitchUserToken($impersonated, 'main', $impersonated->getRoles(), $originalToken);

        $loggedUser = $this->createMock(LoggedUser::class);
        $loggedUser->expects($this->never())->method('reset');

        $sut = new UserImpersonationListener($this->securityWithToken($originalToken), $loggedUser);
        $sut(new SwitchUserEvent(new Request(), $impersonated, $switchToken));

        $event = $this->spy->lastEvent();
        $this->assertInstanceOf(UserImpersonationStarted::class, $event);
        $this->assertTrue($event->impersonatedUserId()->equals($impersonated->id()));
        $this->assertTrue($event->impersonatorId()->equals($impersonator->id()));
        $this->assertTrue($event->aggregateRootId()->equals($impersonated->id()));
    }

    public function testExitingPublishesTheEndOfTheImpersonation(): void
    {
        $impersonator = new SecurityUser(UserMother::superAdminUser());
        $impersonated = new SecurityUser(UserMother::fromUsernameAndRole('user', Role::User));

        $originalToken = $this->tokenFor($impersonator);
        $switchToken = new SwitchUserToken($impersonated, 'main', $impersonated->getRoles(), $originalToken);

        $sut = new UserImpersonationListener($this->securityWithToken($switchToken), $this->createStub(LoggedUser::class));
        $sut(new SwitchUserEvent(new Request(), $impersonator, $originalToken));

        $event = $this->spy->lastEvent();
        $this->assertInstanceOf(UserImpersonationEnded::class, $event);
        $this->assertTrue($event->impersonatedUserId()->equals($impersonated->id()));
        $this->assertTrue($event->impersonatorId()->equals($impersonator->id()));
        $this->assertTrue($event->aggregateRootId()->equals($impersonated->id()));
    }

    public function testExitingResetsTheLoggedUserAfterPublishingTheEnd(): void
    {
        $impersonator = new SecurityUser(UserMother::superAdminUser());
        $impersonated = new SecurityUser(UserMother::fromUsernameAndRole('user', Role::User));

        $originalToken = $this->tokenFor($impersonator);
        $switchToken = new SwitchUserToken($impersonated, 'main', $impersonated->getRoles(), $originalToken);

        $loggedUser = $this->createMock(LoggedUser::class);
        $loggedUser->expects($this->once())
            ->method('reset')
            ->willReturnCallback(function (): void {
                $this->assertInstanceOf(UserImpersonationEnded::class, $this->spy->lastEvent());
            })
        ;

        $sut = new UserImpersonationListener($this->securityWithToken($switchToken), $loggedUser);
        $sut(new SwitchUserEvent(new Request(), $impersonator, $originalToken));
    }

    public function testNothingIsPublishedWithoutCurrentToken(): void
    {
        $impersonator = new SecurityUser(UserMother::superAdminUser());

        $sut = new UserImpersonationListener($this->securityWithToken(null), $this->createStub(LoggedUser::class));
        $sut(new SwitchUserEvent(new Request(), $impersonator, $this->tokenFor($impersonator)));

        $this->assertCount(0, $this->spy->events());
    }

    private function tokenFor(SecurityUser $user): TokenInterface
    {
        return new UsernamePasswordToken($user, 'main', $user->getRoles());
    }

    private function securityWithToken(?TokenInterface $token): Security
    {
        $security = $this->createStub(Security::class);
        $security->method('getToken')->willReturn($token);

        return $security;
    }
}
