<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\Impersonation;

use App\Security\Application\Action;
use App\Security\Application\Impersonation\ImpersonationGuard;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Domain\Model\SignatureRequest\SigningWhileImpersonatingException;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Shared\Application\CurrentImpersonation\StubCurrentSessionImpersonationProvider;
use PHPUnit\Framework\TestCase;

class ImpersonationGuardTest extends TestCase
{
    public function testNothingIsDeniedWithoutImpersonation(): void
    {
        $sut = new ImpersonationGuard(new StubCurrentSessionImpersonationProvider());

        $sut->denyWhileImpersonatingUser(UserMother::random(), Action::Edit);
        $sut->denySigningWhileImpersonating();

        $this->addToAssertionCount(2);
    }

    public function testDeniesActionsWhileImpersonatingUser(): void
    {
        $sut = new ImpersonationGuard(new StubCurrentSessionImpersonationProvider(impersonatingUser: true));

        $this->expectException(UnauthorizedActionException::class);

        $sut->denyWhileImpersonatingUser(UserMother::random(), Action::Edit);
    }

    public function testDoesNotDenyActionsWhileImpersonatingAccount(): void
    {
        $sut = new ImpersonationGuard(new StubCurrentSessionImpersonationProvider(accountImpersonation: true));

        $sut->denyWhileImpersonatingUser(UserMother::random(), Action::Edit);

        $this->addToAssertionCount(1);
    }

    public function testDeniesSigningWhileImpersonatingUser(): void
    {
        $sut = new ImpersonationGuard(new StubCurrentSessionImpersonationProvider(impersonatingUser: true));

        $this->expectException(SigningWhileImpersonatingException::class);

        $sut->denySigningWhileImpersonating();
    }

    public function testDeniesSigningWhileImpersonatingAccount(): void
    {
        $sut = new ImpersonationGuard(new StubCurrentSessionImpersonationProvider(accountImpersonation: true));

        $this->expectException(SigningWhileImpersonatingException::class);

        $sut->denySigningWhileImpersonating();
    }
}
