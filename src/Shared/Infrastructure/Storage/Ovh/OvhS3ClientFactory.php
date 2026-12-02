<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Storage\Ovh;

use AsyncAws\Core\AwsError\XmlAwsErrorFactory;
use AsyncAws\Core\HttpClient\AwsRetryStrategy;
use AsyncAws\S3\S3Client;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\RetryableHttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class OvhS3ClientFactory
{
    public function __construct(
        private readonly string $endpoint,
        private readonly string $region,
        private readonly string $accessKey,
        private readonly string $secretKey,
        private readonly ?HttpClientInterface $httpClient = null,
        private readonly int $timeout = 600,
    ) {}

    public function create(): S3Client
    {
        if ('' === $this->endpoint || '' === $this->region || '' === $this->accessKey || '' === $this->secretKey) {
            throw new \InvalidArgumentException('OVH S3 storage is enabled but OVH_S3_* variables are not configured');
        }

        if ($this->timeout < 1) {
            throw new \InvalidArgumentException('OVH_S3_TIMEOUT must be at least 1 second');
        }

        return new S3Client(
            [
                'endpoint' => $this->endpoint,
                'region' => $this->region,
                'accessKeyId' => $this->accessKey,
                'accessKeySecret' => $this->secretKey,
                'pathStyleEndpoint' => 'true',
            ],
            null,
            $this->httpClient(),
        );
    }

    private function httpClient(): HttpClientInterface
    {
        if (null !== $this->httpClient) {
            return $this->httpClient;
        }

        return new RetryableHttpClient(
            HttpClient::create(['timeout' => $this->timeout]),
            new AwsRetryStrategy(AwsRetryStrategy::DEFAULT_RETRY_STATUS_CODES, 1000, 2.0, 0, 0.1, new XmlAwsErrorFactory()),
            3,
        );
    }
}
