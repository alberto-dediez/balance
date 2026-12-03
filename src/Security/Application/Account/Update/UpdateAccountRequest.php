<?php

declare(strict_types=1);

namespace App\Security\Application\Account\Update;

use App\CarbonFootprint\Domain\Model\EmissionFactorGroup\EmissionFactorGroupId;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\Account\AccountType;
use App\Shared\Application\CommandBus\Command;

class UpdateAccountRequest implements Command
{
    public function __construct(
        public AccountId $accountId,
        public string $name,
        public bool $active,
        public ?EmissionFactorGroupId $emissionFactorGroupId = null,
        public AccountType $type = AccountType::Standard,
        public ?AccountId $consultantAccountId = null,
        public bool $distributor = false,
        public bool $reportCanEditTexts = false,
        public bool $reportAutoReview = true,
        public bool $featureAccountTripCalculator = true,
        public bool $featurePropertyTripCalculators = true,
        public bool $featureEvents = true,
        public bool $featureCompensation = true,
        public bool $featureOrganizationalCarbonFootprint = true,
        public bool $featureContests = false,
        public bool $apiTokensEnabled = false,
    ) {}
}
