<?php

declare(strict_types=1);

namespace App\Tests\Unit\DataExchange\Application\Exportation;

use App\Security\Domain\Model\User\User;

class FakeFilterAuthorizedExportationType extends FakeExportationType
{
    public function __construct(
        private readonly bool $authorizedForFilter = true,
        bool $authorized = true,
        string $code = 'users',
    ) {
        parent::__construct(authorized: $authorized, code: $code);
    }

    public function isAuthorized(User $user, ?object $filter = null): bool
    {
        return null === $filter ? parent::isAuthorized($user) : $this->authorizedForFilter;
    }
}
