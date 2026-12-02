<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Infrastructure\Symfony\Security;

use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\User;
use App\Security\Domain\Model\User\UserId;
use App\Security\Infrastructure\Symfony\Security\SecurityUser;
use PHPUnit\Framework\TestCase;

class SecurityUserTest extends TestCase
{
    private const string HASH = '$2y$13$abcdefghijklmnopqrstuuF1Z5h7v8dGq0wJ3rKxH0bS2nLmQpTeW';

    public function testTheSerializedUserKeepsAFingerprintOfThePassword(): void
    {
        $restored = $this->restore(new SecurityUser($this->user(self::HASH)));

        $this->assertSame(8, strlen((string) $restored->getPassword()));
        $this->assertNotSame(self::HASH, $restored->getPassword());
    }

    public function testItIsEqualToTheSameUserReloaded(): void
    {
        $user = $this->user(self::HASH);

        $restored = $this->restore(new SecurityUser($user));

        $this->assertTrue($restored->isEqualTo(new SecurityUser($user)));
    }

    public function testItIsNotEqualWhenThePasswordHasChanged(): void
    {
        $user = $this->user(self::HASH);

        $restored = $this->restore(new SecurityUser($user));

        $this->assertFalse($restored->isEqualTo(new SecurityUser($this->user('$2y$13$anotherhash', $user->id()))));
    }

    public function testASessionWithoutPasswordIsNotEqual(): void
    {
        $user = $this->user(self::HASH);

        $original = new SecurityUser($this->user('', $user->id()));

        $this->assertFalse($original->isEqualTo(new SecurityUser($user)));
    }

    private function user(string $password, ?UserId $id = null): User
    {
        return new User(
            id: $id ?? UserId::generate(),
            username: 'user@dediez.software',
            password: $password,
            roles: [Role::User],
        );
    }

    private function restore(SecurityUser $user): SecurityUser
    {
        $restored = unserialize(serialize($user));

        $this->assertInstanceOf(SecurityUser::class, $restored);

        return $restored;
    }
}
