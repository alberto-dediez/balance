<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Infrastructure\DataExchange;

use App\Security\Application\User\Export\UsersExportFilter;
use App\Security\Application\User\UserAuthorizer;
use App\Security\Domain\Model\Account\Account;
use App\Security\Domain\Model\User\Role;
use App\Security\Infrastructure\DataExchange\UsersExportationType;
use App\Security\Infrastructure\Persistence\InMemory\Repository\InMemoryAccountRepository;
use App\Security\Infrastructure\Persistence\InMemory\Repository\InMemoryUserRepository;
use App\Tests\Unit\Security\Application\User\UserAuthorizerMother;
use App\Tests\Unit\Security\Domain\Model\Account\AccountMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Shared\Application\CurrentAccount\StubCurrentAccountIdProvider;
use App\Tests\Unit\Shared\Application\CurrentRoles\StubCurrentRolesProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;

class UsersExportationTypeTest extends TestCase
{
    private Account $accountA;

    private Account $accountB;

    protected function setUp(): void
    {
        $this->accountA = AccountMother::fromName('A');
        $this->accountB = AccountMother::fromName('B');
    }

    public function testAdminsCanOpenTheScreenAndExportAllAccounts(): void
    {
        $sut = $this->sut(UserAuthorizerMother::withCurrentAccount($this->accountA->id()));

        $admin = UserMother::fromUsernameAndRoleAndAccount('admin', Role::Admin, $this->accountA->id());

        $this->assertTrue($sut->isAuthorized($admin));
        $this->assertTrue($sut->isAuthorized($admin, new UsersExportFilter()));
    }

    public function testSuperAdminsCanExportAnyAccount(): void
    {
        $sut = $this->sut(UserAuthorizerMother::withCurrentAccount($this->accountA->id()));

        $superAdmin = UserMother::fromUsernameAndRoleAndAccount('superadmin', Role::SuperAdmin, $this->accountA->id());

        $this->assertTrue($sut->isAuthorized($superAdmin, $this->filterOf($this->accountB)));
    }

    public function testOwnersCannotOpenTheScreen(): void
    {
        $sut = $this->sut(UserAuthorizerMother::withCurrentAccount($this->accountA->id()));

        $owner = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, $this->accountA->id());

        $this->assertFalse($sut->isAuthorized($owner));
    }

    public function testOwnersCannotExportAllAccounts(): void
    {
        $sut = $this->sut(UserAuthorizerMother::withCurrentAccount($this->accountA->id()));

        $owner = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, $this->accountA->id());

        $this->assertFalse($sut->isAuthorized($owner, new UsersExportFilter()));
    }

    public function testOwnersCannotExportAnotherAccount(): void
    {
        $sut = $this->sut(UserAuthorizerMother::withCurrentAccount($this->accountA->id()));

        $owner = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, $this->accountA->id());

        $this->assertFalse($sut->isAuthorized($owner, $this->filterOf($this->accountB)));
    }

    public function testOwnersCanExportTheirCurrentAccount(): void
    {
        $sut = $this->sut(UserAuthorizerMother::withCurrentAccount($this->accountA->id()));

        $owner = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, $this->accountA->id());

        $this->assertTrue($sut->isAuthorized($owner, $this->filterOf($this->accountA)));
    }

    public function testImpersonatingSuperAdminsCannotExportAllAccounts(): void
    {
        $sut = $this->sut(new UserAuthorizer(
            new StubCurrentAccountIdProvider($this->accountA->id()),
            new StubCurrentRolesProvider([Role::Owner]),
        ));

        $superAdmin = UserMother::fromUsernameAndRole('superadmin', Role::SuperAdmin);

        $this->assertFalse($sut->isAuthorized($superAdmin, new UsersExportFilter()));
    }

    public function testUsersCannotExportTheirAccount(): void
    {
        $sut = $this->sut(UserAuthorizerMother::withCurrentAccount($this->accountA->id()));

        $user = UserMother::fromUsernameAndRoleAndAccount('user', Role::User, $this->accountA->id());

        $this->assertFalse($sut->isAuthorized($user, $this->filterOf($this->accountA)));
    }

    private function sut(UserAuthorizer $authorizer): UsersExportationType
    {
        return new UsersExportationType(
            new InMemoryUserRepository(),
            new InMemoryAccountRepository(),
            $authorizer,
            new IdentityTranslator(),
        );
    }

    private function filterOf(Account $account): UsersExportFilter
    {
        $filter = new UsersExportFilter();
        $filter->account = $account;

        return $filter;
    }
}
