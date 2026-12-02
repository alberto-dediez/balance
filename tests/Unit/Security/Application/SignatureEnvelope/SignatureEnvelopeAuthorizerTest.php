<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\SignatureEnvelope;

use App\Security\Application\Action;
use App\Security\Application\SignatureEnvelope\SignatureEnvelopeAuthorizer;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeId;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\UserId;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use PHPUnit\Framework\TestCase;

class SignatureEnvelopeAuthorizerTest extends TestCase
{
    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
    }

    public function testOnlyAdminsCanListAndView(): void
    {
        $subject = new SignatureEnvelope(SignatureEnvelopeId::generate());
        $sut = new SignatureEnvelopeAuthorizer();

        $this->assertTrue($sut->canDoThat($subject, Action::List, UserMother::adminUser()));
        $this->assertTrue($sut->canDoThat($subject, Action::View, UserMother::superAdminUser()));
        $this->assertFalse($sut->canDoThat($subject, Action::List, UserMother::ownerUser()));
        $this->assertFalse($sut->canDoThat($subject, Action::View, UserMother::registeredUser()));
    }

    public function testRegisterWithCurrentAccount(): void
    {
        $subject = new SignatureEnvelope(SignatureEnvelopeId::generate());
        $sut = new SignatureEnvelopeAuthorizer();

        $this->assertTrue($sut->canDoThat($subject, Action::Register, UserMother::adminUser()));
        $this->assertTrue($sut->canDoThat($subject, Action::Register, UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, AccountId::generate())));
        $this->assertFalse($sut->canDoThat($subject, Action::Register, UserMother::registeredUser()));
    }

    public function testNobodyCanEdit(): void
    {
        $this->assertFalse((new SignatureEnvelopeAuthorizer())->canDoThat(SignatureEnvelopeMother::registered(), Action::Edit, UserMother::superAdminUser()));
    }

    public function testRequesterOrAdminCanCancelACancellableEnvelope(): void
    {
        $requester = UserMother::fromUsernameAndRoleAndId('requester', Role::Owner, UserId::generate());
        $envelope = SignatureEnvelopeMother::from(id: (string) SignatureEnvelopeId::generate(), requestedBy: (string) $requester->id());
        $sut = new SignatureEnvelopeAuthorizer();

        $this->assertTrue($sut->canDoThat($envelope, Action::Remove, $requester));
        $this->assertTrue($sut->canDoThat($envelope, Action::Remove, UserMother::adminUser()));
        $this->assertFalse($sut->canDoThat($envelope, Action::Remove, UserMother::ownerUser()));
    }

    public function testNotCancellableEnvelopesCannotBeCancelled(): void
    {
        $sut = new SignatureEnvelopeAuthorizer();

        $this->assertFalse($sut->canDoThat(SignatureEnvelopeMother::completed(1), Action::Remove, UserMother::adminUser()));

        $cancelled = SignatureEnvelopeMother::registered();
        $cancelled->cancel(UserId::generate());

        $this->assertFalse($sut->canDoThat($cancelled, Action::Remove, UserMother::adminUser()));
    }
}
