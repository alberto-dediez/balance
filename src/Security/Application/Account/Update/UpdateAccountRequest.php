<?php

declare(strict_types=1);

namespace App\Security\Application\Account\Update;

use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\Account\AccountType;
use App\Shared\Application\CommandBus\Command;

class UpdateAccountRequest implements Command
{
    public function __construct(
        public AccountId $accountId,
        public string $name,
        public bool $active,
        public AccountType $type = AccountType::Standard,
        public ?AccountId $consultantAccountId = null,
        public bool $apiTokensEnabled = false,
    ) {}
}
