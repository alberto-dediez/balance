<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\Account;

class MultipleAccountTypesException extends \RuntimeException
{
    /**
     * @param list<string> $flags
     */
    public function __construct(array $flags)
    {
        parent::__construct(
            sprintf('An account cannot have more than one type: %s', implode(', ', $flags)),
        );
    }
}
