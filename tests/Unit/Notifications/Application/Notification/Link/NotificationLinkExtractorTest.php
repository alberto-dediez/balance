<?php

declare(strict_types=1);

namespace App\Tests\Unit\Notifications\Application\Notification\Link;

use App\Notifications\Application\Notification\Link\NotificationLinkExtractor;
use PHPUnit\Framework\TestCase;

class NotificationLinkExtractorTest extends TestCase
{
    /**
     * @return array<string, array{string, string, ?string}>
     */
    public static function bodies(): array
    {
        return [
            'relative path' => ['<p>Hecho. <a href="/es/imports/users/1">Ver</a></p>', 'app.test', '/es/imports/users/1'],
            'single quotes and entities' => ['<a class="x" href=\'/es/a?b=1&amp;c=2\'>Ver</a>', 'app.test', '/es/a?b=1&c=2'],
            'absolute with same host' => ['<a href="https://app.test/es/tasks/1">Ver</a>', 'app.test', 'https://app.test/es/tasks/1'],
            'uppercase host with port' => ['<a href="http://APP.TEST:8080/es/x">Ver</a>', 'app.test', 'http://APP.TEST:8080/es/x'],
            'another domain' => ['<a href="https://otro.com/x">Ver</a>', 'app.test', null],
            'first link external' => ['<a href="https://otro.com/x">A</a> <a href="/es/x">B</a>', 'app.test', null],
            'protocol relative' => ['<a href="//otro.com/x">Ver</a>', 'app.test', null],
            'backslash' => ['<a href="/\otro.com">Ver</a>', 'app.test', null],
            'javascript' => ['<a href="javascript:alert(1)">Ver</a>', 'app.test', null],
            'mailto' => ['<a href="mailto:a@b.c">Ver</a>', 'app.test', null],
            'anchor' => ['<a href="#x">Ver</a>', 'app.test', null],
            'relative without slash' => ['<a href="es/x">Ver</a>', 'app.test', null],
            'empty href' => ['<a href="">Ver</a>', 'app.test', null],
            'first anchor without href' => ['<a name="x">sin href</a> <a href="/es/x">B</a>', 'app.test', '/es/x'],
            'data-href before href' => ['<a data-href="/es/x" href="/es/y">Ver</a>', 'app.test', '/es/y'],
            'no links' => ['Cuerpo', 'app.test', null],
            'empty body' => ['', 'app.test', null],
            'empty host with relative path' => ['<a href="/es/x">Ver</a>', '', '/es/x'],
            'empty host with absolute url' => ['<a href="https://app.test/x">Ver</a>', '', null],
        ];
    }

    /**
     * @dataProvider bodies
     */
    public function testExtract(string $body, string $host, ?string $expected): void
    {
        $sut = new NotificationLinkExtractor();

        $this->assertSame($expected, $sut->extract($body, $host));
    }
}
