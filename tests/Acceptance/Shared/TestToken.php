<?php

declare(strict_types=1);

namespace App\Tests\Acceptance\Shared;

final class TestToken
{
    private const string PLACEHOLDER = '{token}';

    public static function value(): string
    {
        return (string) getenv('TEST_TOKEN');
    }

    public static function replace(string $text): string
    {
        return str_replace(self::PLACEHOLDER, self::value(), $text);
    }
}
