<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\Account;

enum AccountType: string
{
    case Standard = 'Standard';
    case Consultant = 'Consultant';
    case Distributor = 'Distributor';

    public function flag(): ?string
    {
        return match ($this) {
            self::Standard => null,
            self::Consultant => 'consultant',
            self::Distributor => 'distributor',
        };
    }

    public function style(): string
    {
        return match ($this) {
            self::Standard => 'bg-secondary-subtle text-secondary',
            self::Consultant => 'bg-info-subtle text-info',
            self::Distributor => 'bg-success-subtle text-success',
        };
    }

    /**
     * @return array<string, bool>
     */
    public function flags(): array
    {
        $flags = [];
        foreach (self::cases() as $case) {
            $flag = $case->flag();
            if (null !== $flag) {
                $flags[$flag] = $case === $this;
            }
        }

        return $flags;
    }

    /**
     * @param array<string, bool> $flags
     */
    public static function fromFlags(array $flags): self
    {
        $casesByFlag = [];
        foreach (self::cases() as $case) {
            $flag = $case->flag();
            if (null !== $flag) {
                $casesByFlag[$flag] = $case;
            }
        }

        $unknownFlags = array_diff(array_keys($flags), array_keys($casesByFlag));
        if ([] !== $unknownFlags) {
            throw new \InvalidArgumentException(sprintf('Unknown account type flags: %s', implode(', ', $unknownFlags)));
        }

        $activeFlags = array_keys(array_filter($flags));
        if (count($activeFlags) > 1) {
            throw new MultipleAccountTypesException($activeFlags);
        }

        if (1 === count($activeFlags)) {
            return $casesByFlag[$activeFlags[0]];
        }

        return self::Standard;
    }

    public function withFlag(string $flag, bool $value): self
    {
        return self::fromFlags([...$this->flags(), $flag => $value]);
    }
}
