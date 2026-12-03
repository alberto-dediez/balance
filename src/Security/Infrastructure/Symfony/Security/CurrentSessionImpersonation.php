<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Symfony\Security;

use App\Shared\Application\CurrentImpersonation\CurrentSessionImpersonationProvider;

class CurrentSessionImpersonation implements CurrentSessionImpersonationProvider
{
    public function __construct(
        private readonly LoggedUser $loggedUser,
        private readonly ImpersonatedAccount $impersonatedAccount,
    ) {}

    public function isImpersonatingUser(): bool
    {
        return $this->loggedUser->isImpersonated();
    }

    public function hasActiveImpersonation(): bool
    {
        return $this->isImpersonatingUser() || $this->impersonatedAccount->isImpersonating();
    }
}
