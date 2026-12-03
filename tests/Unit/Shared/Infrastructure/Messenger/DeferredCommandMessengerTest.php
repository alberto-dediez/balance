<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Messenger;

use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\User\UserId;
use App\Shared\Application\CommandBus\CommandBusDispatcher;
use App\Shared\Application\CommandBus\DeferredCommand;
use App\Shared\Infrastructure\Messenger\DeferredCommandMessenger;
use App\Shared\Infrastructure\Messenger\DeferredMessage;
use App\Shared\Infrastructure\Messenger\EnqueueCommandResponse;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Stamp\DelayStamp;

class DeferredCommandMessengerTest extends TestCase
{
    private FakeMessageBus $messageBus;
    private StubImpersonatedAccount $impersonatedAccount;
    private SpyLoggedUser $loggedUser;
    private DeferredCommandMessenger $sut;

    protected function setUp(): void
    {
        CommandBusDispatcher::instance()->reset();
        $this->messageBus = new FakeMessageBus();
        $this->impersonatedAccount = new StubImpersonatedAccount();
        $this->loggedUser = new SpyLoggedUser();
        $this->sut = new DeferredCommandMessenger($this->messageBus, $this->impersonatedAccount, $this->loggedUser);
    }

    public function testIsHandledForDeferredCommand(): void
    {
        $command = new DeferredCommand(new FakeInnerCommand());

        $this->assertTrue($this->sut->isHandled($command));
    }

    public function testIsNotHandledForOtherCommands(): void
    {
        $this->assertFalse($this->sut->isHandled(new FakeInnerCommand()));
    }

    public function testHandleDispatchesDeferredMessageToMessageBus(): void
    {
        $user = UserMother::adminUser();
        $inner = new FakeInnerCommand();
        $command = new DeferredCommand($inner);

        $this->sut->handle($command, $user);

        $dispatched = $this->messageBus->lastDispatched();
        $this->assertInstanceOf(DeferredMessage::class, $dispatched);
        $this->assertSame($inner, $dispatched->command());
        $this->assertTrue($user->id()->equals($dispatched->userId()));
    }

    public function testHandleDispatchesDeferredMessageWithoutImpersonatedAccountWhenNotImpersonating(): void
    {
        $command = new DeferredCommand(new FakeInnerCommand());

        $this->sut->handle($command, UserMother::adminUser());

        $dispatched = $this->messageBus->lastDispatched();
        $this->assertInstanceOf(DeferredMessage::class, $dispatched);
        $this->assertNull($dispatched->impersonatedAccountId());
    }

    public function testHandleDispatchesDeferredMessageWithImpersonatedAccountWhenImpersonating(): void
    {
        $accountId = AccountId::generate();
        $this->impersonatedAccount->setAccountId($accountId);

        $command = new DeferredCommand(new FakeInnerCommand());

        $this->sut->handle($command, UserMother::adminUser());

        $dispatched = $this->messageBus->lastDispatched();
        $this->assertInstanceOf(DeferredMessage::class, $dispatched);
        $dispatchedAccountId = $dispatched->impersonatedAccountId();
        $this->assertInstanceOf(AccountId::class, $dispatchedAccountId);
        $this->assertTrue($accountId->equals($dispatchedAccountId));
    }

    public function testHandleDispatchesDeferredMessageWithoutImpersonatorWhenNotImpersonatingUser(): void
    {
        $command = new DeferredCommand(new FakeInnerCommand());

        $this->sut->handle($command, UserMother::adminUser());

        $dispatched = $this->messageBus->lastDispatched();
        $this->assertInstanceOf(DeferredMessage::class, $dispatched);
        $this->assertNull($dispatched->impersonatorId());
    }

    public function testHandleDispatchesDeferredMessageWithImpersonatorWhenImpersonatingUser(): void
    {
        $impersonator = UserMother::superAdminUser();
        $this->loggedUser->forceImpersonator($impersonator);

        $command = new DeferredCommand(new FakeInnerCommand());

        $this->sut->handle($command, UserMother::adminUser());

        $dispatched = $this->messageBus->lastDispatched();
        $this->assertInstanceOf(DeferredMessage::class, $dispatched);
        $dispatchedImpersonatorId = $dispatched->impersonatorId();
        $this->assertInstanceOf(UserId::class, $dispatchedImpersonatorId);
        $this->assertTrue($impersonator->id()->equals($dispatchedImpersonatorId));
    }

    public function testHandleReturnsEnqueueCommandResponse(): void
    {
        $user = UserMother::adminUser();
        $command = new DeferredCommand(new FakeInnerCommand());

        $result = $this->sut->handle($command, $user);

        $this->assertInstanceOf(EnqueueCommandResponse::class, $result);
    }

    public function testHandleDispatchesWithoutDelayStampWhenNoExecuteAtGiven(): void
    {
        $command = new DeferredCommand(new FakeInnerCommand());

        $this->sut->handle($command, UserMother::adminUser());

        $this->assertNull($this->messageBus->lastStampOfType(DelayStamp::class));
    }

    public function testHandleAddsDelayStampWhenExecuteAtIsInTheFuture(): void
    {
        $executeAt = (new \DateTimeImmutable('NOW'))->modify('+10 minutes');
        $command = new DeferredCommand(new FakeInnerCommand(), executeAt: $executeAt);

        $this->sut->handle($command, UserMother::adminUser());

        $stamp = $this->messageBus->lastStampOfType(DelayStamp::class);
        $this->assertInstanceOf(DelayStamp::class, $stamp);
        // ~10 minutes in milliseconds, tolerating the second elapsed during the test.
        $this->assertGreaterThan(590_000, $stamp->getDelay());
        $this->assertLessThanOrEqual(600_000, $stamp->getDelay());
    }

    public function testHandleDoesNotAddDelayStampWhenExecuteAtIsInThePast(): void
    {
        $executeAt = (new \DateTimeImmutable('NOW'))->modify('-10 minutes');
        $command = new DeferredCommand(new FakeInnerCommand(), executeAt: $executeAt);

        $this->sut->handle($command, UserMother::adminUser());

        $this->assertNull($this->messageBus->lastStampOfType(DelayStamp::class));
    }
}
