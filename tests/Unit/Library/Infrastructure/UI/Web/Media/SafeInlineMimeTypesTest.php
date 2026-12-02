<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\UI\Web\Media;

use App\Library\Infrastructure\UI\Web\Media\SafeInlineMimeTypes;
use PHPUnit\Framework\TestCase;

class SafeInlineMimeTypesTest extends TestCase
{
    /**
     * @dataProvider mimeTypes
     */
    public function testItOnlyAllowsSafeMimeTypesInline(string $mimeType, bool $expected): void
    {
        $this->assertSame($expected, SafeInlineMimeTypes::allows($mimeType));
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function mimeTypes(): array
    {
        return [
            'png' => ['image/png', true],
            'pdf' => ['application/pdf', true],
            'html' => ['text/html', false],
            'svg' => ['image/svg+xml', false],
            'xhtml' => ['application/xhtml+xml', false],
            'html with charset' => ['text/html; charset=utf-8', false],
            'uppercase png' => ['IMAGE/PNG', true],
        ];
    }
}
