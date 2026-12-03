<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Symfony\Event;

use App\Security\Infrastructure\Symfony\Security\SecurityUser;
use App\Shared\Domain\Event\DomainEventPublisher;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Http\Event\LogoutEvent;

#[AsEventListener]
class LogoutEventListener
{
    public function __invoke(LogoutEvent $event): void
    {
        $token = $event->getToken();
        $user = $token?->getUser();

        if (!$user instanceof SecurityUser) {
            return;
        }

        if ($token instanceof SwitchUserToken) {
            $impersonator = $token->getOriginalToken()->getUser();

            if ($impersonator instanceof SecurityUser) {
                DomainEventPublisher::instance()
                    ->publish(
                        new UserImpersonationEnded(
                            impersonatedUserId: $user->id(),
                            impersonatorId: $impersonator->id(),
                        ),
                    )
                ;
            }
        }

        DomainEventPublisher::instance()
            ->publish(
                new UserLoggedOut(
                    userId: $user->id(),
                ),
            )
        ;
    }
}
