<?php

declare(strict_types=1);

namespace App\Security\Application\User;

use App\Security\Domain\Model\User\Role;

final class UserImpersonationPolicy
{
    /** @var list<Role> */
    private readonly array $impersonatorRoles;

    /**
     * @param list<string> $impersonatorRoles
     */
    public function __construct(array $impersonatorRoles = [Role::SuperAdmin->value])
    {
        $roles = [];

        foreach ($impersonatorRoles as $value) {
            $value = trim($value);

            if ('' === $value) {
                continue;
            }

            $role = Role::tryFrom($value);

            if (!in_array($role, [Role::Admin, Role::SuperAdmin], true)) {
                throw new \InvalidArgumentException(sprintf('Rol no permitido para suplantar usuarios: "%s"', $value));
            }

            $roles[] = $role;
        }

        $this->impersonatorRoles = $roles;
    }

    public function allowsImpersonatorRole(Role $role): bool
    {
        return in_array($role, $this->impersonatorRoles, true);
    }
}
