<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Infrastructure\Timestamp;

use App\Security\Domain\Model\SignatureEnvelope\TimestampUnavailableException;
use App\Security\Infrastructure\Timestamp\Rfc3161TimestampAuthority;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class Rfc3161TimestampAuthorityTest extends TestCase
{
    private const string URL = 'https://tsa.example.com/tsr';

    public function testIsDisabledWithAnEmptyUrl(): void
    {
        $this->assertFalse((new Rfc3161TimestampAuthority(new MockHttpClient(), ''))->isEnabled());
        $this->assertTrue((new Rfc3161TimestampAuthority(new MockHttpClient(), self::URL))->isEnabled());
    }

    public function testBuildsTheExpectedDerRequest(): void
    {
        $imprint = str_repeat("\xAB", 32);
        $nonce = "\x01\x02\x03\x04\x05\x06\x07\x08";

        $expected = "\x30\x43"
            . "\x02\x01\x01"
            . "\x30\x31\x30\x0d\x06\x09\x60\x86\x48\x01\x65\x03\x04\x02\x01\x05\x00\x04\x20" . $imprint
            . "\x02\x08" . $nonce
            . "\x01\x01\xff";

        $this->assertSame(bin2hex($expected), bin2hex(Rfc3161TimestampAuthority::buildRequest($imprint, $nonce)));
    }

    public function testRequestCarriesTheHeaderAndTheImprint(): void
    {
        $sha = hash('sha256', 'document');
        $capturedMethod = '';
        $capturedUrl = '';
        $capturedHeaders = [];
        $capturedBody = '';

        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$capturedMethod, &$capturedUrl, &$capturedHeaders, &$capturedBody, $sha): MockResponse {
            $capturedMethod = $method;
            $capturedUrl = $url;
            $capturedHeaders = (array) ($options['headers'] ?? []);
            $capturedBody = (string) ($options['body'] ?? '');

            return $this->grantedResponse($sha);
        });

        (new Rfc3161TimestampAuthority($client, self::URL, 'user', 'pass'))->stamp($sha);

        $this->assertSame('POST', $capturedMethod);
        $this->assertSame(self::URL, $capturedUrl);
        $this->assertContains('Content-Type: application/timestamp-query', $capturedHeaders);
        $this->assertStringContainsString((string) hex2bin($sha), $capturedBody);
        $this->assertSame(69, strlen($capturedBody));
    }

    public function testGrantedResponseReturnsTheBody(): void
    {
        $sha = hash('sha256', 'document');
        $response = $this->grantedResponse($sha);

        $body = (new Rfc3161TimestampAuthority(new MockHttpClient($response), self::URL))->stamp($sha);

        $this->assertStringContainsString((string) hex2bin($sha), $body);
        $this->assertStringStartsWith("\x30", $body);
    }

    public function testGrantedWithModsIsAccepted(): void
    {
        $sha = hash('sha256', 'document');

        $body = (new Rfc3161TimestampAuthority(new MockHttpClient($this->grantedResponse($sha, 1)), self::URL))->stamp($sha);

        $this->assertNotSame('', $body);
    }

    public function testHttpErrorThrows(): void
    {
        $this->expectException(TimestampUnavailableException::class);

        (new Rfc3161TimestampAuthority(new MockHttpClient(new MockResponse('error', ['http_code' => 500])), self::URL))->stamp(hash('sha256', 'document'));
    }

    public function testWrongContentTypeThrows(): void
    {
        $sha = hash('sha256', 'document');
        $response = new MockResponse($this->grantedBody($sha), ['response_headers' => ['Content-Type' => 'text/html']]);

        $this->expectException(TimestampUnavailableException::class);

        (new Rfc3161TimestampAuthority(new MockHttpClient($response), self::URL))->stamp($sha);
    }

    public function testRejectionStatusThrows(): void
    {
        $sha = hash('sha256', 'document');

        $this->expectException(TimestampUnavailableException::class);

        (new Rfc3161TimestampAuthority(new MockHttpClient($this->grantedResponse($sha, 2)), self::URL))->stamp($sha);
    }

    public function testResponseWithoutTheImprintThrows(): void
    {
        $this->expectException(TimestampUnavailableException::class);

        (new Rfc3161TimestampAuthority(new MockHttpClient($this->grantedResponse(hash('sha256', 'other'))), self::URL))->stamp(hash('sha256', 'document'));
    }

    public function testTransportErrorThrows(): void
    {
        $this->expectException(TimestampUnavailableException::class);

        (new Rfc3161TimestampAuthority(new MockHttpClient(new MockResponse('', ['error' => 'timeout'])), self::URL))->stamp(hash('sha256', 'document'));
    }

    private function grantedResponse(string $sha, int $status = 0): MockResponse
    {
        return new MockResponse($this->grantedBody($sha, $status), [
            'http_code' => 200,
            'response_headers' => ['Content-Type' => 'application/timestamp-reply'],
        ]);
    }

    private function grantedBody(string $sha, int $status = 0): string
    {
        $statusInfo = "\x30\x03\x02\x01" . chr($status);
        $token = "\x30\x22\x04\x20" . hex2bin($sha);
        $content = $statusInfo . $token;

        return "\x30" . chr(strlen($content)) . $content;
    }
}
