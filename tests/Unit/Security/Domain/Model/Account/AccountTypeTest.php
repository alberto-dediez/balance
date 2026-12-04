<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Domain\Model\Account;

use App\Security\Domain\Model\Account\AccountType;
use PHPUnit\Framework\TestCase;

class AccountTypeTest extends TestCase
{
    public function testFromNoFlagsIsStandard(): void
    {
        $this->assertSame(AccountType::Standard, AccountType::fromFlags([]));
    }

    public function testFromConsultantFlagOffIsStandard(): void
    {
        $this->assertSame(AccountType::Standard, AccountType::fromFlags(['consultant' => false]));
    }

    public function testFromConsultantFlagOnIsConsultant(): void
    {
        $this->assertSame(AccountType::Consultant, AccountType::fromFlags(['consultant' => true]));
    }

    public function testFromUnknownFlagThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        AccountType::fromFlags(['unknown' => true]);
    }

    public function testFlagsOfStandard(): void
    {
        $this->assertSame(['consultant' => false], AccountType::Standard->flags());
    }

    public function testFlagsOfConsultant(): void
    {
        $this->assertSame(['consultant' => true], AccountType::Consultant->flags());
    }

    public function testWithConsultantFlagOnFromStandardIsConsultant(): void
    {
        $this->assertSame(AccountType::Consultant, AccountType::Standard->withFlag('consultant', true));
    }

    public function testWithConsultantFlagOffFromConsultantIsStandard(): void
    {
        $this->assertSame(AccountType::Standard, AccountType::Consultant->withFlag('consultant', false));
    }

    public function testStyleOfStandard(): void
    {
        $this->assertSame('bg-secondary-subtle text-secondary', AccountType::Standard->style());
    }

    public function testStyleOfConsultant(): void
    {
        $this->assertSame('bg-info-subtle text-info', AccountType::Consultant->style());
    }
}
