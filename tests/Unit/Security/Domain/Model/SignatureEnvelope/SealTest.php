<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Domain\Model\SignatureEnvelope;

use App\Security\Domain\Model\SignatureEnvelope\Seal;
use PHPUnit\Framework\TestCase;

class SealTest extends TestCase
{
    public function testSealIsDeterministic(): void
    {
        $this->assertSame(Seal::of('payload', 'secret')->value(), Seal::of('payload', 'secret')->value());
        $this->assertSame(64, strlen(Seal::of('payload', 'secret')->value()));
    }

    public function testSealChangesWithPayloadOrSecret(): void
    {
        $seal = Seal::of('payload', 'secret')->value();

        $this->assertNotSame($seal, Seal::of('payload2', 'secret')->value());
        $this->assertNotSame($seal, Seal::of('payload', 'secret2')->value());
    }

    public function testMatches(): void
    {
        $seal = Seal::of('payload', 'secret');

        $this->assertTrue($seal->matches('payload', 'secret'));
        $this->assertFalse($seal->matches('other', 'secret'));
        $this->assertFalse($seal->matches('payload', 'other'));
    }
}
