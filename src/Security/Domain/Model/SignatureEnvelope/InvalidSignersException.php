<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

class InvalidSignersException extends \InvalidArgumentException
{
    /** @param array<string, int|string> $parameters */
    public function __construct(
        string $message,
        private readonly array $parameters = [],
    ) {
        parent::__construct($message, 400);
    }

    public static function empty(): self
    {
        return new self('Indica al menos un firmante.');
    }

    public static function tooMany(int $max): self
    {
        return new self('No se admiten más de {max} firmantes.', ['{max}' => $max]);
    }

    public static function duplicated(string $contact): self
    {
        return new self('El firmante {contact} está repetido.', ['{contact}' => $contact]);
    }

    /** @return array<string, int|string> */
    public function parameters(): array
    {
        return $this->parameters;
    }
}
