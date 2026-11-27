<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Timestamp;

use App\Security\Domain\Model\SignatureEnvelope\TimestampAuthority;
use App\Security\Domain\Model\SignatureEnvelope\TimestampUnavailableException;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[When(env: 'dev')]
#[When(env: 'prod')]
class Rfc3161TimestampAuthority implements TimestampAuthority
{
    private const string SHA256_ALGORITHM = "\x30\x0d\x06\x09\x60\x86\x48\x01\x65\x03\x04\x02\x01\x05\x00";
    private const int TIMEOUT = 10;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $url = '',
        private readonly string $username = '',
        #[\SensitiveParameter]
        private readonly string $password = '',
    ) {}

    public function isEnabled(): bool
    {
        return '' !== $this->url;
    }

    public function stamp(string $sha256Hex): string
    {
        $imprint = hex2bin($sha256Hex);

        if (false === $imprint || 32 !== strlen($imprint)) {
            throw new TimestampUnavailableException('La huella no es un SHA-256 válido.');
        }

        $options = [
            'headers' => ['Content-Type' => 'application/timestamp-query'],
            'body' => self::buildRequest($imprint, self::nonce()),
            'timeout' => self::TIMEOUT,
            'max_duration' => self::TIMEOUT,
        ];

        if ('' !== $this->username) {
            $options['auth_basic'] = [$this->username, $this->password];
        }

        try {
            $response = $this->httpClient->request('POST', $this->url, $options);
            $statusCode = $response->getStatusCode();
            $headers = $response->getHeaders(false);
            $body = $response->getContent(false);
        } catch (ExceptionInterface $e) {
            throw new TimestampUnavailableException(sprintf('La autoridad de sellado no responde: %s', $e->getMessage()), 0, $e);
        }

        if (200 !== $statusCode) {
            throw new TimestampUnavailableException(sprintf('La autoridad de sellado ha respondido con el código HTTP %d.', $statusCode));
        }

        $contentType = $headers['content-type'][0] ?? '';

        if (!str_starts_with(strtolower($contentType), 'application/timestamp-reply')) {
            throw new TimestampUnavailableException(sprintf('La autoridad de sellado ha respondido con un tipo de contenido no válido (%s).', $contentType));
        }

        $status = self::responseStatus($body);

        if (0 !== $status && 1 !== $status) {
            throw new TimestampUnavailableException(sprintf('La autoridad de sellado ha rechazado la petición (estado %s).', $status ?? 'desconocido'));
        }

        if (!str_contains($body, $imprint)) {
            throw new TimestampUnavailableException('La respuesta de la autoridad de sellado no contiene la huella enviada.');
        }

        return $body;
    }

    public static function buildRequest(string $imprint, string $nonce): string
    {
        $messageImprint = "\x30\x31" . self::SHA256_ALGORITHM . "\x04\x20" . $imprint;
        $content = "\x02\x01\x01" . $messageImprint . "\x02\x08" . $nonce . "\x01\x01\xff";

        return "\x30" . chr(strlen($content)) . $content;
    }

    private static function nonce(): string
    {
        $nonce = random_bytes(8);
        $nonce[0] = chr(random_int(0x01, 0x7F));

        return $nonce;
    }

    private static function responseStatus(string $body): ?int
    {
        $offset = 0;

        foreach ([0x30, 0x30, 0x02] as $expectedTag) {
            $offset = self::skipHeader($body, $offset, $expectedTag);

            if (null === $offset) {
                return null;
            }
        }

        return ord($body[$offset]);
    }

    private static function skipHeader(string $body, int $offset, int $expectedTag): ?int
    {
        if (!isset($body[$offset + 1]) || $expectedTag !== ord($body[$offset])) {
            return null;
        }

        $length = ord($body[$offset + 1]);
        $offset += 2;

        if ($length > 0x80) {
            $offset += $length - 0x80;
        }

        return $offset < strlen($body) ? $offset : null;
    }
}
