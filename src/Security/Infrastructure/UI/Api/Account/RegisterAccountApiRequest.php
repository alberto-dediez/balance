<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\UI\Api\Account;

use OpenApi\Attributes as OA;

class RegisterAccountApiRequest
{
    public function __construct(
        #[OA\Property(
            type: 'string',
            example: 'Bioscore',
        )]
        public string $name = '',
        #[OA\Property(
            type: 'boolean',
            example: true,
        )]
        public bool $active = false,
        #[OA\Property(
            type: 'boolean',
            example: false,
        )]
        public bool $consultant = false,
        #[OA\Property(
            type: 'boolean',
            example: false,
        )]
        public bool $distributor = false,
    ) {}
}
