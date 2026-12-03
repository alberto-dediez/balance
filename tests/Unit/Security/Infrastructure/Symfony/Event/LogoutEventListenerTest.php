<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Infrastructure\Symfony\Event;

use App\Security\Domain\Model\User\Role;
use App\Security\Infrastructure\Symfony\Event\LogoutEventListener;
use App\Security\Infrastructure\Symfony\Event\UserImpersonationEnded;
use App\Security\Infrastructure\Symfony\Event\UserLoggedOut;
use App\Security\Infrastructure\Symfony\Security\SecurityUser;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Shared\Domain\Event\SpyDomainEventSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Http\Event\LogoutEvent;

class LogoutEventListenerTest extends TestCase
{
    private SpyDomainEventSubscriber $spy;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
        $this->spy = new SpyDomainEventSubscriber();
    }

    public function testLogoutPublishesUserLoggedOut(): void
    {
        $user = new SecurityUser(UserMother::fromUsernameAndRole('user', Role::User));

        (new LogoutEventListener())(new LogoutEvent(new Request(), new UsernamePasswordToken($user, 'main', $user->getRoles())));

        $events = $this->spy->events();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(UserLoggedOut::class, $events[0]);
    }

    public function testLogoutWhileImpersonatingPublishesTheEndOfTheImpersonation(): void
    {
        $impersonator = new SecurityUser(UserMother::superAdminUser());
        $impersonated = new SecurityUser(UserMother::fromUsernameAndRole('user', Role::User));

        $token = new SwitchUserToken(
            $impersonated,
            'main',
            $impersonated->getRoles(),
            new UsernamePasswordToken($impersonator, 'main', $impersonator->getRoles()),
        );

        (new LogoutEventListener())(new LogoutEvent(new Request(), $token));

        $events = $this->spy->events();
        $this->assertCount(2, $events);
        $this->assertInstanceOf(UserImpersonationEnded::class, $events[0]);
        $this->assertTrue($events[0]->impersonatedUserId()->equals($impersonated->id()));
        $this->assertTrue($events[0]->impersonatorId()->equals($impersonator->id()));
        $this->assertInstanceOf(UserLoggedOut::class, $events[1]);
    }

    public function testNothingIsPublishedWithoutToken(): void
    {
        (new LogoutEventListener())(new LogoutEvent(new Request(), null));

        $this->assertCount(0, $this->spy->events());
    }
}
