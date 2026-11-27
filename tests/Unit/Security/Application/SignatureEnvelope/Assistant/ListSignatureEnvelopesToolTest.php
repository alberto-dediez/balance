<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\SignatureEnvelope\Assistant;

use App\Security\Application\SignatureEnvelope\Assistant\ListSignatureEnvelopesTool;
use App\Security\Application\SignatureEnvelope\List\ListSignatureEnvelopesService;
use App\Security\Application\SignatureEnvelope\SignatureEnvelopeAuthorizer;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeId;
use App\Security\Infrastructure\Persistence\InMemory\Repository\InMemorySignatureEnvelopeRepository;
use App\Shared\Application\Assistant\ToolArguments;
use App\Shared\Application\Assistant\ToolArgumentsFactory;
use App\Shared\Application\Assistant\ToolContext;
use App\Shared\Application\Assistant\ToolMode;
use App\Shared\Application\Assistant\ToolResult;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeMother;
use App\Tests\Unit\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepositoryMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use PHPUnit\Framework\TestCase;

class ListSignatureEnvelopesToolTest extends TestCase
{
    private InMemorySignatureEnvelopeRepository $signatureEnvelopes;

    private ListSignatureEnvelopesTool $sut;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();

        $this->signatureEnvelopes = SignatureEnvelopeRepositoryMother::inMemory();
        $authorizer = new SignatureEnvelopeAuthorizer();
        $this->sut = new ListSignatureEnvelopesTool(new ListSignatureEnvelopesService($this->signatureEnvelopes, $authorizer), $authorizer);
    }

    public function testIsAReadToolAvailableOnlyToAdmins(): void
    {
        $this->assertSame('list_signature_envelopes', $this->sut->name());
        $this->assertSame(ToolMode::Read, $this->sut->mode());
        $this->assertTrue($this->sut->isAvailableTo(UserMother::adminUser()));
        $this->assertFalse($this->sut->isAvailableTo(UserMother::registeredUser()));
    }

    public function testListsTheSignatureEnvelopesOfAnAccount(): void
    {
        $accountId = (string) AccountId::generate();
        $envelope = SignatureEnvelopeMother::fromIdAccountAndSigners((string) SignatureEnvelopeId::generate(), $accountId, 3);
        $this->signatureEnvelopes->add($envelope);
        $this->signatureEnvelopes->add(SignatureEnvelopeMother::fromIdAccountAndSigners((string) SignatureEnvelopeId::generate(), (string) AccountId::generate(), 1));

        $result = $this->sut->execute($this->arguments(['accountId' => $accountId, 'status' => 'Pending']), UserMother::adminUser(), $this->context());

        $item = $result->data['signatureEnvelopes'][0];

        $this->assertSame(1, $result->data['total']);
        $this->assertSame((string) $envelope->id(), $item['id']);
        $this->assertSame($accountId, $item['accountId']);
        $this->assertSame('Pending', $item['status']);
        $this->assertSame('test.pdf', $item['document']);
        $this->assertSame(['Signer 1', 'Signer 2', 'Signer 3'], $item['signers']);
        $this->assertSame(0, $item['signed']);
        $this->assertSame('route:admin_signature_envelopes_show?signatureEnvelopeId=' . $envelope->id(), $item['href']);
        $this->assertSame(['id', 'href', 'accountId', 'status', 'document', 'signers', 'signed', 'registeredAt', 'expiresAt'], array_keys($item));
        $this->assertSame('admin_signature_envelopes', $result->link?->route);
    }

    public function testReturnsAtMostTheMaximumNumberOfItems(): void
    {
        for ($i = 0; $i < ToolResult::ITEMS_MAX_COUNT + 5; ++$i) {
            $this->signatureEnvelopes->add(SignatureEnvelopeMother::random());
        }

        $result = $this->sut->execute($this->arguments(['limit' => 50]), UserMother::adminUser(), $this->context());

        $this->assertCount(ToolResult::ITEMS_MAX_COUNT, $result->data['signatureEnvelopes']);
    }

    /** @param array<string, mixed> $raw */
    private function arguments(array $raw): ToolArguments
    {
        return ToolArgumentsFactory::create($this->sut->parameters(), $raw, $this->context());
    }

    private function context(): ToolContext
    {
        return new ToolContext(new \DateTimeImmutable('2026-11-16 10:00:00'), new \DateTimeZone('Europe/Madrid'));
    }
}
