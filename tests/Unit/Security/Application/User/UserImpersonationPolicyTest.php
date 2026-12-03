<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\User;

use App\Security\Application\User\UserImpersonationPolicy;
use App\Security\Domain\Model\User\Role;
use PHPUnit\Framework\TestCase;

class UserImpersonationPolicyTest extends TestCase
{
    public function testOnlySuperAdminsByDefault(): void
    {
        $sut = new UserImpersonationPolicy();

        $this->assertTrue($sut->allowsImpersonatorRole(Role::SuperAdmin));
        $this->assertFalse($sut->allowsImpersonatorRole(Role::Admin));
        $this->assertFalse($sut->allowsImpersonatorRole(Role::Owner));
        $this->assertFalse($sut->allowsImpersonatorRole(Role::User));
    }

    public function testSuperAdminsAndAdmins(): void
    {
        $sut = new UserImpersonationPolicy(['ROLE_SUPER_ADMIN', 'ROLE_ADMIN']);

        $this->assertTrue($sut->allowsImpersonatorRole(Role::SuperAdmin));
        $this->assertTrue($sut->allowsImpersonatorRole(Role::Admin));
    }

    public function testNobodyWithAnEmptyList(): void
    {
        $sut = new UserImpersonationPolicy([]);

        $this->assertFalse($sut->allowsImpersonatorRole(Role::SuperAdmin));
        $this->assertFalse($sut->allowsImpersonatorRole(Role::Admin));
    }

    public function testNobodyWithAnEmptyValue(): void
    {
        $sut = new UserImpersonationPolicy(['']);

        $this->assertFalse($sut->allowsImpersonatorRole(Role::SuperAdmin));
        $this->assertFalse($sut->allowsImpersonatorRole(Role::Admin));
    }

    public function testValuesAreTrimmed(): void
    {
        $sut = new UserImpersonationPolicy([' ROLE_ADMIN ']);

        $this->assertTrue($sut->allowsImpersonatorRole(Role::Admin));
        $this->assertFalse($sut->allowsImpersonatorRole(Role::SuperAdmin));
    }

    public function testOwnerRoleIsNotAllowed(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new UserImpersonationPolicy(['ROLE_OWNER']);
    }

    public function testUnknownRoleIsNotAllowed(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new UserImpersonationPolicy(['FOO']);
    }
}
