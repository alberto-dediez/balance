<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Domain\Model\SignatureEnvelope;

use App\Security\Domain\Model\SignatureEnvelope\ContactMasker;
use PHPUnit\Framework\TestCase;

class ContactMaskerTest extends TestCase
{
    public function testMaskEmail(): void
    {
        $this->assertSame('a***@example.com', ContactMasker::maskEmail('alba@example.com'));
        $this->assertSame('a@', ContactMasker::maskEmail('a'));
    }

    public function testMaskPhone(): void
    {
        $this->assertSame('********678', ContactMasker::maskPhone('+3460012678'));
        $this->assertSame('12', ContactMasker::maskPhone('12'));
    }
}
