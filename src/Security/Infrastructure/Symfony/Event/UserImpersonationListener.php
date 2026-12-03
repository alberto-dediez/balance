<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Symfony\Event;

use App\Security\Infrastructure\Symfony\Security\LoggedUser;
use App\Security\Infrastructure\Symfony\Security\SecurityUser;
use App\Shared\Domain\Event\DomainEventPublisher;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Http\Event\SwitchUserEvent;

#[AsEventListener]
class UserImpersonationListener
{
    public function __construct(private readonly Security $security, private readonly LoggedUser $loggedUser) {}

    public function __invoke(SwitchUserEvent $event): void
    {
        $token = $event->getToken();

        if ($token instanceof SwitchUserToken) {
            $impersonated = $event->getTargetUser();
            $impersonator = $token->getOriginalToken()->getUser();

            if (!$impersonated instanceof SecurityUser || !$impersonator instanceof SecurityUser) {
                return;
            }

            DomainEventPublisher::instance()
                ->publish(
                    new UserImpersonationStarted(
                        impersonatedUserId: $impersonated->id(),
                        impersonatorId: $impersonator->id(),
                    ),
                )
            ;

            return;
        }

        $impersonator = $event->getTargetUser();
        $impersonated = $this->security->getToken()?->getUser();

        if (!$impersonated instanceof SecurityUser || !$impersonator instanceof SecurityUser) {
            return;
        }

        DomainEventPublisher::instance()
            ->publish(
                new UserImpersonationEnded(
                    impersonatedUserId: $impersonated->id(),
                    impersonatorId: $impersonator->id(),
                ),
            )
        ;

        $this->loggedUser->reset();
    }
}
