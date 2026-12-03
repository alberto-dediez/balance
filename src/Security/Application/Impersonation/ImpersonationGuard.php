<?php

declare(strict_types=1);

namespace App\Security\Application\Impersonation;

use App\Security\Application\Action;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Domain\Model\SignatureRequest\SigningWhileImpersonatingException;
use App\Shared\Application\CurrentImpersonation\CurrentSessionImpersonationProvider;

final readonly class ImpersonationGuard
{
    public function __construct(private CurrentSessionImpersonationProvider $sessionImpersonation) {}

    public function denyWhileImpersonatingUser(mixed $subject, Action $action): void
    {
        if ($this->sessionImpersonation->isImpersonatingUser()) {
            throw new UnauthorizedActionException($subject, $action);
        }
    }

    public function denySigningWhileImpersonating(): void
    {
        if ($this->sessionImpersonation->hasActiveImpersonation()) {
            throw new SigningWhileImpersonatingException();
        }
    }
}
