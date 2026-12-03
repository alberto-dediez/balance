<?php

declare(strict_types=1);

namespace App\Shared\Application\CurrentImpersonation;

interface CurrentSessionImpersonationProvider
{
    public function isImpersonatingUser(): bool;

    public function hasActiveImpersonation(): bool;
}
