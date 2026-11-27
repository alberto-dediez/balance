<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope;

use App\Security\Application\AbstractAuthorizer;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\User;

final class SignatureEnvelopeAuthorizer extends AbstractAuthorizer
{
    protected function canRegister(mixed $subject, User $user): bool
    {
        return $this->canList($subject, $user) || null !== $this->currentAccountId($user);
    }

    protected function canView(mixed $subject, User $user): bool
    {
        return $this->isAdministrator($user);
    }

    protected function canList(mixed $subject, User $user): bool
    {
        return $this->isAdministrator($user);
    }

    protected function canEdit(mixed $subject, User $user): bool
    {
        return false;
    }

    protected function canRemove(mixed $subject, User $user): bool
    {
        assert($subject instanceof SignatureEnvelope);

        if (!$subject->isCancellable()) {
            return false;
        }

        if (null !== $subject->requestedBy() && $subject->requestedBy()->equals($user->id())) {
            return true;
        }

        return $this->isAdministrator($user);
    }

    public function supports(mixed $subject): bool
    {
        return $subject instanceof SignatureEnvelope;
    }

    private function isAdministrator(User $user): bool
    {
        return $this->userHasRole($user, Role::SuperAdmin) || $this->userHasRole($user, Role::Admin);
    }
}
