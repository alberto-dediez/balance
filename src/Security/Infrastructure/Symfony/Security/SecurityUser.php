<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Symfony\Security;

use App\Security\Domain\Model\User\User;

use function PHPUnit\Framework\assertNotEmpty;

use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

class SecurityUser extends User implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface
{
    public function getRoles(): array
    {
        $roles = [];

        foreach ($this->roles() as $role) {
            $roles[] = $role->value;
        }

        return $roles;
    }

    #[\Deprecated]
    public function eraseCredentials(): void {}

    /**
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        $data = get_object_vars($this);

        if ('' !== $this->password) {
            $data['password'] = hash('crc32c', $this->password);
        }

        return $data;
    }

    public function getUserIdentifier(): string
    {
        assertNotEmpty($this->username);

        return $this->username;
    }

    public function getPassword(): ?string
    {
        return $this->password();
    }

    public function isEqualTo(UserInterface $user): bool
    {
        if ($user->getUserIdentifier() !== $this->getUserIdentifier() || $user->getRoles() != $this->getRoles()) {
            return false;
        }

        if (!$user instanceof PasswordAuthenticatedUserInterface || '' === $this->password) {
            return false;
        }

        $password = $user->getPassword() ?? '';

        return $this->password === hash('crc32c', $password) || $this->password === $password;
    }

    public function __construct(User $user)
    {
        parent::__construct(
            id: $user->id(),
            username: $user->username(),
            password: $user->password(),
            accountId: $user->accountId(),
            account: $user->account(),
            roles: $user->roles(),
            events: $user->recordedEvents(),
            registeredAt: $user->registeredAt() ?? new \DateTimeImmutable('NOW'),
            preferredLocale: $user->preferredLocale(),
            pictureId: $user->pictureId(),
            twoFactorMethod: $user->twoFactorMethod(),
            totpSecret: $user->totpSecret(),
            pendingTotpSecret: $user->pendingTotpSecret(),
            twoFactorChallenge: $user->twoFactorChallenge(),
        );
    }
}
