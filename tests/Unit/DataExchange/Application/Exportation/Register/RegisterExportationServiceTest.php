<?php

declare(strict_types=1);

namespace App\Tests\Unit\DataExchange\Application\Exportation\Register;

use App\DataExchange\Application\Exportation\Execute\ExecuteExportationRequest;
use App\DataExchange\Application\Exportation\ExportationAuthorizer;
use App\DataExchange\Application\Exportation\Register\RegisterExportationRequest;
use App\DataExchange\Application\Exportation\Register\RegisterExportationService;
use App\DataExchange\Domain\Model\Exportation\ExportationFormat;
use App\DataExchange\Domain\Model\Exportation\ExportationRegistered;
use App\DataExchange\Domain\Model\Exportation\ExportationStatus;
use App\DataExchange\Domain\Model\Exportation\ExportationTypeFactory;
use App\DataExchange\Infrastructure\Persistence\InMemory\Repository\InMemoryExportationRepository;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\User;
use App\Shared\Application\CommandBus\CommandBusDispatcher;
use App\Shared\Application\CommandBus\DeferredCommand;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\DataExchange\Application\Exportation\ExportationAuthorizerMother;
use App\Tests\Unit\DataExchange\Application\Exportation\FakeExportationType;
use App\Tests\Unit\DataExchange\Application\Exportation\FakeFilterAuthorizedExportationType;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Shared\Application\CommandBus\SluttyCommandHandler;
use App\Tests\Unit\Shared\Application\CurrentAccount\StubCurrentAccountIdProvider;
use App\Tests\Unit\Shared\Application\CurrentRoles\StubCurrentRolesProvider;
use App\Tests\Unit\Shared\Domain\Event\SpyDomainEventSubscriber;
use PHPUnit\Framework\TestCase;

class RegisterExportationServiceTest extends TestCase
{
    private SpyDomainEventSubscriber $spySubscriber;

    private SluttyCommandHandler $spyCommandBus;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
        CommandBusDispatcher::instance()->reset();

        $this->spySubscriber = new SpyDomainEventSubscriber();
        $this->spyCommandBus = new SluttyCommandHandler();
    }

    public function testUseCase(): void
    {
        $repository = new InMemoryExportationRepository();
        $factory = new ExportationTypeFactory([new FakeExportationType()]);

        $sut = new RegisterExportationService($repository, $factory, ExportationAuthorizerMother::create(), 7);

        $user = UserMother::fromUsernameAndRoleAndAccount('admin', Role::Admin, AccountId::generate());

        $request = new RegisterExportationRequest(
            type: 'users',
            format: ExportationFormat::Xlsx,
            columns: ['username'],
            filter: new \stdClass(),
            accountId: $user->accountId(),
        );

        $response = $sut($request, $user);

        $persisted = $repository->find($response->exportationId);

        $this->assertNotNull($persisted);
        $this->assertSame(ExportationStatus::Started, $persisted->status());

        $lastEvent = $this->spySubscriber->lastEvent();
        $this->assertInstanceOf(ExportationRegistered::class, $lastEvent);
        $this->assertTrue($persisted->id()->equals($lastEvent->exportationId()));

        $commands = $this->spyCommandBus->commands();
        $this->assertCount(1, $commands);
        $this->assertInstanceOf(DeferredCommand::class, $commands[0]['command']);
        $this->assertInstanceOf(ExecuteExportationRequest::class, $commands[0]['command']->command());
    }

    public function testUnauthorizedType(): void
    {
        $repository = new InMemoryExportationRepository();
        $factory = new ExportationTypeFactory([new FakeExportationType(authorized: false)]);

        $sut = new RegisterExportationService($repository, $factory, ExportationAuthorizerMother::create(), 7);

        $user = UserMother::fromUsernameAndRoleAndAccount('admin', Role::Admin, AccountId::generate());

        try {
            $sut($this->requestFor($user->accountId()), $user);
            $this->fail('The exportation should not be registered');
        } catch (\RuntimeException $exception) {
            $this->assertNotInstanceOf(UnauthorizedActionException::class, $exception);
            $this->assertSame('Export type not allowed', $exception->getMessage());
        }

        $this->assertSame([], $repository->findExpired(new \DateTimeImmutable('+1 year')));
    }

    public function testTheRequestFilterReachesTheType(): void
    {
        $repository = new InMemoryExportationRepository();
        $type = new FakeExportationType();

        $sut = new RegisterExportationService($repository, new ExportationTypeFactory([$type]), ExportationAuthorizerMother::create(), 7);

        $user = UserMother::fromUsernameAndRoleAndAccount('admin', Role::Admin, AccountId::generate());
        $request = $this->requestFor($user->accountId());

        $sut($request, $user);

        $this->assertSame($request->filter, $type->receivedFilter());
    }

    public function testTypeDeniesTheExportationByTheRequestFilter(): void
    {
        $repository = new InMemoryExportationRepository();
        $request = $this->requestFor(null);
        $deniedFilter = $request->filter;

        $type = new FakeExportationType(
            authorization: static fn(User $user, ?object $filter): bool => $filter !== $deniedFilter,
        );

        $sut = new RegisterExportationService($repository, new ExportationTypeFactory([$type]), ExportationAuthorizerMother::create(), 7);

        $owner = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, AccountId::generate());

        try {
            $sut($request, $owner);
            $this->fail('The exportation should not be registered');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Export type not allowed', $exception->getMessage());
        }

        $this->assertSame([], $repository->findExpired(new \DateTimeImmutable('+1 year')));
    }

    public function testUsersRegisterExportationsOfTheirCurrentAccountWhenTheTypeAllowsIt(): void
    {
        $accountId = AccountId::generate();
        $user = UserMother::fromUsernameAndRoleAndAccount('user', Role::User, $accountId);

        $this->assertRegistered($accountId, $user, $accountId);
    }

    public function testUsersCannotRegisterExportationsOfAnotherAccount(): void
    {
        $accountId = AccountId::generate();
        $user = UserMother::fromUsernameAndRoleAndAccount('user', Role::User, $accountId);

        $this->assertDenied($accountId, $user, AccountId::generate());
    }

    public function testOwnersCannotRegisterExportationsOfAnotherAccount(): void
    {
        $accountId = AccountId::generate();
        $owner = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, $accountId);

        $this->assertDenied($accountId, $owner, AccountId::generate());
    }

    public function testOwnersRegisterExportationsOfTheirCurrentAccount(): void
    {
        $accountId = AccountId::generate();
        $owner = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, $accountId);

        $this->assertRegistered($accountId, $owner, $accountId);
    }

    public function testRejectsAFilterTheUserCannotExport(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Export type not allowed');

        $sut = new RegisterExportationService(
            new InMemoryExportationRepository(),
            new ExportationTypeFactory([new FakeFilterAuthorizedExportationType(authorizedForFilter: false)]),
            ExportationAuthorizerMother::create(),
            7,
        );

        $user = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, AccountId::generate());

        $sut($this->requestFor($user->accountId()), $user);
    }

    public function testDoesNotPersistNorDispatchWhenTheFilterIsRejected(): void
    {
        $repository = new InMemoryExportationRepository();

        $sut = new RegisterExportationService(
            $repository,
            new ExportationTypeFactory([new FakeFilterAuthorizedExportationType(authorizedForFilter: false)]),
            ExportationAuthorizerMother::create(),
            7,
        );

        $user = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, AccountId::generate());

        try {
            $sut($this->requestFor($user->accountId()), $user);
            self::fail('Expected the filter to be rejected');
        } catch (\RuntimeException $exception) {
            self::assertSame('Export type not allowed', $exception->getMessage());
        }

        self::assertSame([], $repository->findExpired(new \DateTimeImmutable('+100 years')));
        self::assertSame([], $this->spySubscriber->events());
        self::assertSame([], $this->spyCommandBus->commands());
    }

    public function testRegistersWhenTheFilterIsAuthorized(): void
    {
        $repository = new InMemoryExportationRepository();

        $sut = new RegisterExportationService(
            $repository,
            new ExportationTypeFactory([new FakeFilterAuthorizedExportationType(authorizedForFilter: true)]),
            ExportationAuthorizerMother::create(),
            7,
        );

        $user = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, AccountId::generate());

        $response = $sut($this->requestFor($user->accountId()), $user);

        self::assertNotNull($repository->find($response->exportationId));

        $commands = $this->spyCommandBus->commands();
        self::assertCount(1, $commands);
        self::assertInstanceOf(DeferredCommand::class, $commands[0]['command']);
    }

    public function testAUserOfTheCurrentAccountRegistersWhenTheTypeAuthorizesIt(): void
    {
        $accountId = AccountId::generate();
        $repository = new InMemoryExportationRepository();

        $sut = new RegisterExportationService(
            $repository,
            new ExportationTypeFactory([new FakeExportationType()]),
            ExportationAuthorizerMother::withCurrentAccount($accountId),
            7,
        );

        $user = UserMother::fromUsernameAndRoleAndAccount('user', Role::User, $accountId);

        $response = $sut($this->requestFor($accountId), $user);

        self::assertNotNull($repository->find($response->exportationId));
    }

    public function testAUserCannotRegisterAnExportationForAnotherAccount(): void
    {
        $accountId = AccountId::generate();
        $repository = new InMemoryExportationRepository();

        $sut = new RegisterExportationService(
            $repository,
            new ExportationTypeFactory([new FakeExportationType()]),
            ExportationAuthorizerMother::withCurrentAccount($accountId),
            7,
        );

        $user = UserMother::fromUsernameAndRoleAndAccount('user', Role::User, $accountId);

        try {
            $sut($this->requestFor(AccountId::generate()), $user);
            self::fail('Expected the registration to be denied');
        } catch (UnauthorizedActionException) {
        }

        self::assertSame([], $repository->findExpired(new \DateTimeImmutable('+100 years')));
        self::assertSame([], $this->spyCommandBus->commands());
    }

    public function testAnOwnerCannotRegisterAnExportationForAnotherAccount(): void
    {
        $accountId = AccountId::generate();
        $repository = new InMemoryExportationRepository();

        $sut = new RegisterExportationService(
            $repository,
            new ExportationTypeFactory([new FakeExportationType()]),
            ExportationAuthorizerMother::withCurrentAccount($accountId),
            7,
        );

        $owner = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, $accountId);

        try {
            $sut($this->requestFor(AccountId::generate()), $owner);
            self::fail('Expected the registration to be denied');
        } catch (UnauthorizedActionException) {
        }

        self::assertSame([], $repository->findExpired(new \DateTimeImmutable('+100 years')));
    }

    public function testAnAdminImpersonatingAnAccountRegistersAnExportation(): void
    {
        $accountId = AccountId::generate();
        $repository = new InMemoryExportationRepository();

        $sut = new RegisterExportationService(
            $repository,
            new ExportationTypeFactory([new FakeExportationType()]),
            new ExportationAuthorizer(
                new StubCurrentAccountIdProvider($accountId),
                new StubCurrentRolesProvider([Role::Owner, Role::User]),
            ),
            7,
        );

        $response = $sut($this->requestFor($accountId), UserMother::adminUser());

        self::assertNotNull($repository->find($response->exportationId));
    }

    public function testTheExportationIsRegisteredByTheUserAndForTheAccountOfTheRequest(): void
    {
        $accountId = AccountId::generate();
        $repository = new InMemoryExportationRepository();

        $sut = new RegisterExportationService(
            $repository,
            new ExportationTypeFactory([new FakeExportationType()]),
            ExportationAuthorizerMother::withCurrentAccount($accountId),
            7,
        );

        $owner = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, $accountId);

        $response = $sut($this->requestFor($accountId), $owner);

        $persisted = $repository->find($response->exportationId);

        self::assertNotNull($persisted);
        self::assertEquals($owner->id(), $persisted->registeredBy());
        self::assertEquals($accountId, $persisted->accountId());
    }

    public function testIsHandled(): void
    {
        $sut = new RegisterExportationService(
            new InMemoryExportationRepository(),
            new ExportationTypeFactory([new FakeExportationType()]),
            ExportationAuthorizerMother::create(),
            7,
        );

        $this->assertTrue($sut->isHandled(new RegisterExportationRequest(
            type: 'users',
            format: ExportationFormat::Xlsx,
            columns: ['username'],
            filter: new \stdClass(),
        )));
    }

    private function assertRegistered(AccountId $currentAccountId, User $user, AccountId $requestAccountId): void
    {
        $repository = new InMemoryExportationRepository();

        $sut = new RegisterExportationService(
            $repository,
            new ExportationTypeFactory([new FakeExportationType()]),
            ExportationAuthorizerMother::withCurrentAccount($currentAccountId),
            7,
        );

        $response = $sut($this->requestFor($requestAccountId), $user);

        $this->assertNotNull($repository->find($response->exportationId));
    }

    private function assertDenied(AccountId $currentAccountId, User $user, AccountId $requestAccountId): void
    {
        $repository = new InMemoryExportationRepository();

        $sut = new RegisterExportationService(
            $repository,
            new ExportationTypeFactory([new FakeExportationType()]),
            ExportationAuthorizerMother::withCurrentAccount($currentAccountId),
            7,
        );

        try {
            $sut($this->requestFor($requestAccountId), $user);
            $this->fail('The exportation should not be registered');
        } catch (UnauthorizedActionException) {
        }

        $this->assertSame([], $repository->findExpired(new \DateTimeImmutable('+1 year')));
    }

    private function requestFor(?AccountId $accountId): RegisterExportationRequest
    {
        return new RegisterExportationRequest(
            type: 'users',
            format: ExportationFormat::Xlsx,
            columns: ['username'],
            filter: new \stdClass(),
            accountId: $accountId,
        );
    }
}
