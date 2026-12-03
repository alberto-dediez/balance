<?php

declare(strict_types=1);

namespace App\Security\Application\Account\ChangeConsultantStatus;

use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\Account\AccountType;
use App\Shared\Application\CommandBus\CommandResponse;

class ChangeConsultantStatusResponse implements CommandResponse
{
    public function __construct(
        public AccountId $accountId,
        public bool $consultant = false,
        public AccountType $type = AccountType::Standard,
    ) {}
}
