<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Application\CurrentImpersonation;

use App\Shared\Application\CurrentImpersonation\CurrentSessionImpersonationProvider;

class StubCurrentSessionImpersonationProvider implements CurrentSessionImpersonationProvider
{
    public function __construct(
        private readonly bool $impersonatingUser = false,
        private readonly bool $accountImpersonation = false,
    ) {}

    public function isImpersonatingUser(): bool
    {
        return $this->impersonatingUser;
    }

    public function hasActiveImpersonation(): bool
    {
        return $this->impersonatingUser || $this->accountImpersonation;
    }
}
