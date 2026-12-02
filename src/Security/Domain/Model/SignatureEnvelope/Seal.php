<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

class Seal implements \Stringable
{
    private const HKDF_INFO = 'envelope-seal';
    private const HKDF_LENGTH = 32;

    public function __construct(
        private readonly string $value,
    ) {}

    public static function of(string $payload, #[\SensitiveParameter] string $appSecret): self
    {
        $derivedKey = hash_hkdf('sha256', $appSecret, self::HKDF_LENGTH, self::HKDF_INFO);

        return new self(hash_hmac('sha256', $payload, $derivedKey));
    }

    public function value(): string
    {
        return $this->value;
    }

    public function matches(string $payload, #[\SensitiveParameter] string $appSecret): bool
    {
        return hash_equals($this->value, self::of($payload, $appSecret)->value());
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
