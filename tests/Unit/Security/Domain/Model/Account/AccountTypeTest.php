<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Domain\Model\Account;

use App\Security\Domain\Model\Account\AccountType;
use App\Security\Domain\Model\Account\MultipleAccountTypesException;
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
        $this->assertSame(['consultant' => false, 'distributor' => false], AccountType::Standard->flags());
    }

    public function testFlagsOfConsultant(): void
    {
        $this->assertSame(['consultant' => true, 'distributor' => false], AccountType::Consultant->flags());
    }

    public function testWithConsultantFlagOnFromStandardIsConsultant(): void
    {
        $this->assertSame(AccountType::Consultant, AccountType::Standard->withFlag('consultant', true));
    }

    public function testWithConsultantFlagOffFromConsultantIsStandard(): void
    {
        $this->assertSame(AccountType::Standard, AccountType::Consultant->withFlag('consultant', false));
    }

    public function testFlagOfDistributor(): void
    {
        $this->assertSame('distributor', AccountType::Distributor->flag());
    }

    public function testFlagsOfDistributor(): void
    {
        $this->assertSame(['consultant' => false, 'distributor' => true], AccountType::Distributor->flags());
    }

    public function testFromDistributorFlagOnIsDistributor(): void
    {
        $this->assertSame(AccountType::Distributor, AccountType::fromFlags(['distributor' => true]));
    }

    public function testFromConsultantAndDistributorFlagsOnThrows(): void
    {
        $this->expectException(MultipleAccountTypesException::class);

        AccountType::fromFlags(['consultant' => true, 'distributor' => true]);
    }

    public function testWithDistributorFlagOnFromConsultantThrows(): void
    {
        $this->expectException(MultipleAccountTypesException::class);

        AccountType::Consultant->withFlag('distributor', true);
    }

    public function testWithConsultantFlagOffFromDistributorIsDistributor(): void
    {
        $this->assertSame(AccountType::Distributor, AccountType::Distributor->withFlag('consultant', false));
    }

    public function testStyleOfStandard(): void
    {
        $this->assertSame('bg-secondary-subtle text-secondary', AccountType::Standard->style());
    }

    public function testStyleOfConsultant(): void
    {
        $this->assertSame('bg-info-subtle text-info', AccountType::Consultant->style());
    }

    public function testStyleOfDistributor(): void
    {
        $this->assertSame('bg-success-subtle text-success', AccountType::Distributor->style());
    }
}
