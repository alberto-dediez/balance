<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Timestamp;

use App\Security\Domain\Model\SignatureEnvelope\TimestampAuthority;
use App\Security\Domain\Model\SignatureEnvelope\TimestampUnavailableException;
use Symfony\Component\DependencyInjection\Attribute\When;

#[When(env: 'test')]
class InMemoryTimestampAuthority implements TimestampAuthority
{
    /** @var list<string> */
    private array $stamped = [];

    public function __construct(
        private bool $enabled = false,
        private bool $failing = false,
    ) {}

    public function enable(): void
    {
        $this->enabled = true;
    }

    public function disable(): void
    {
        $this->enabled = false;
    }

    public function fail(): void
    {
        $this->failing = true;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function stamp(string $sha256Hex): string
    {
        $this->stamped[] = $sha256Hex;

        if ($this->failing) {
            throw new TimestampUnavailableException('La autoridad de sellado no responde.');
        }

        return 'TSR' . hex2bin($sha256Hex) . random_bytes(16);
    }

    /** @return list<string> */
    public function stamped(): array
    {
        return $this->stamped;
    }
}
