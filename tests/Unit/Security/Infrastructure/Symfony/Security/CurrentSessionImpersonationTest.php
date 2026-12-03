<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Infrastructure\Symfony\Security;

use App\Security\Domain\Model\Account\AccountRepository;
use App\Security\Domain\Model\User\UserId;
use App\Security\Infrastructure\Persistence\InMemory\Repository\InMemoryUserRepository;
use App\Security\Infrastructure\Symfony\Security\CurrentSessionImpersonation;
use App\Security\Infrastructure\Symfony\Security\ImpersonatedAccount;
use App\Security\Infrastructure\Symfony\Security\LoggedUser;
use App\Tests\Unit\Security\Domain\Model\Account\AccountMother;
use App\Tests\Unit\Security\Domain\Model\Account\AccountRepositoryMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

class CurrentSessionImpersonationTest extends TestCase
{
    public function testNoImpersonation(): void
    {
        $sut = new CurrentSessionImpersonation($this->buildLoggedUser(), $this->buildImpersonatedAccount());

        $this->assertFalse($sut->isImpersonatingUser());
        $this->assertFalse($sut->hasActiveImpersonation());
    }

    public function testUserImpersonation(): void
    {
        $loggedUser = $this->buildLoggedUser();
        $loggedUser->forceImpersonator(UserMother::superAdminUser());

        $sut = new CurrentSessionImpersonation($loggedUser, $this->buildImpersonatedAccount());

        $this->assertTrue($sut->isImpersonatingUser());
        $this->assertTrue($sut->hasActiveImpersonation());
    }

    public function testAccountImpersonation(): void
    {
        $repository = AccountRepositoryMother::inMemory();
        $account = AccountMother::fromName('Acme');
        $repository->add($account);

        $impersonatedAccount = $this->buildImpersonatedAccount($repository);
        $impersonatedAccount->impersonate($account->id(), UserId::generate());

        $sut = new CurrentSessionImpersonation($this->buildLoggedUser(), $impersonatedAccount);

        $this->assertFalse($sut->isImpersonatingUser());
        $this->assertTrue($sut->hasActiveImpersonation());
    }

    private function buildLoggedUser(): LoggedUser
    {
        $security = $this->createStub(Security::class);
        $security->method('getToken')->willReturn(null);

        return new LoggedUser($security, new InMemoryUserRepository());
    }

    private function buildImpersonatedAccount(?AccountRepository $repository = null): ImpersonatedAccount
    {
        $request = Request::create('/');
        $request->setSession(new Session(new MockArraySessionStorage()));

        $requestStack = new RequestStack();
        $requestStack->push($request);

        return new ImpersonatedAccount($requestStack, $repository ?? AccountRepositoryMother::inMemory(), true);
    }
}
