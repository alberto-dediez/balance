<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Storage\Ovh;

use AsyncAws\Core\AwsError\AwsErrorFactoryInterface;
use AsyncAws\Core\AwsError\XmlAwsErrorFactory;
use AsyncAws\Core\Exception\UnparsableResponse;
use AsyncAws\Core\HttpClient\AwsRetryStrategy;
use Symfony\Component\HttpClient\Response\AsyncContext;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

final class OvhRetryStrategy extends AwsRetryStrategy
{
    public const array RETRYABLE_ERROR_CODES = ['RequestTimeout', 'RequestTimeoutException'];

    /**
     * @param array<int, int|string[]> $statusCodes
     */
    public function __construct(
        array $statusCodes = self::DEFAULT_RETRY_STATUS_CODES,
        int $delayMs = 1000,
        float $multiplier = 2.0,
        int $maxDelayMs = 0,
        float $jitter = 0.1,
        private readonly AwsErrorFactoryInterface $errorFactory = new XmlAwsErrorFactory(),
    ) {
        parent::__construct($statusCodes, $delayMs, $multiplier, $maxDelayMs, $jitter, $errorFactory);
    }

    public function shouldRetry(AsyncContext $context, ?string $responseContent, ?TransportExceptionInterface $exception): ?bool
    {
        $decision = parent::shouldRetry($context, $responseContent, $exception);

        if (false !== $decision) {
            return $decision;
        }

        if (400 !== $context->getStatusCode() || null === $responseContent) {
            return false;
        }

        try {
            $error = $this->errorFactory->createFromContent($responseContent, $context->getHeaders());
        } catch (UnparsableResponse) {
            return false;
        }

        return in_array($error->getCode(), self::RETRYABLE_ERROR_CODES, true);
    }
}
