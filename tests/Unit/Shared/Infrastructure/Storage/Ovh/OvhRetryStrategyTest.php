<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Storage\Ovh;

use App\Shared\Infrastructure\Storage\Ovh\OvhRetryStrategy;
use App\Shared\Infrastructure\Storage\Ovh\OvhS3ClientFactory;
use AsyncAws\Core\Exception\Http\ClientException;
use AsyncAws\S3\S3Client;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpClient\RetryableHttpClient;

class OvhRetryStrategyTest extends TestCase
{
    /**
     * @var list<string>
     */
    private array $bodies = [];

    protected function setUp(): void
    {
        $this->bodies = [];
    }

    public function testRetriesRequestTimeout(): void
    {
        $client = $this->createClient([$this->errorResponse(400, 'RequestTimeout'), new MockResponse('', ['http_code' => 200])]);

        $client->putObject(['Bucket' => 'bucket', 'Key' => 'key', 'Body' => 'contents'])->resolve();

        $this->assertSame(['contents', 'contents'], $this->bodies);
    }

    public function testRetriesRequestTimeoutException(): void
    {
        $client = $this->createClient([$this->errorResponse(400, 'RequestTimeoutException'), new MockResponse('', ['http_code' => 200])]);

        $client->putObject(['Bucket' => 'bucket', 'Key' => 'key', 'Body' => 'contents'])->resolve();

        $this->assertCount(2, $this->bodies);
    }

    public function testRetriesRequestTimeoutWithAStreamBody(): void
    {
        $contents = str_repeat('abcdefghij', 5000);
        $localPath = (string) tempnam(sys_get_temp_dir(), 'ovh');
        file_put_contents($localPath, $contents);
        $stream = fopen($localPath, 'rb');
        $this->assertIsResource($stream);

        $client = $this->createClient([$this->errorResponse(400, 'RequestTimeout'), new MockResponse('', ['http_code' => 200])]);

        try {
            $client->putObject(['Bucket' => 'bucket', 'Key' => 'key', 'Body' => $stream, 'ContentLength' => strlen($contents)])->resolve();
        } finally {
            fclose($stream);
            unlink($localPath);
        }

        $this->assertSame([$contents, $contents], $this->bodies);
    }

    public function testDoesNotRetryOtherClientErrors(): void
    {
        $client = $this->createClient([$this->errorResponse(400, 'InvalidArgument'), new MockResponse('', ['http_code' => 200])]);

        try {
            $client->putObject(['Bucket' => 'bucket', 'Key' => 'key', 'Body' => 'contents'])->resolve();
            $this->fail('ClientException expected');
        } catch (ClientException) {
        }

        $this->assertCount(1, $this->bodies);
    }

    public function testStillRetriesThrottling(): void
    {
        $client = $this->createClient([$this->errorResponse(400, 'Throttling'), new MockResponse('', ['http_code' => 200])]);

        $client->putObject(['Bucket' => 'bucket', 'Key' => 'key', 'Body' => 'contents'])->resolve();

        $this->assertCount(2, $this->bodies);
    }

    public function testStillRetriesSlowDownServiceUnavailable(): void
    {
        $client = $this->createClient([$this->errorResponse(503, 'SlowDown'), new MockResponse('', ['http_code' => 200])]);

        $client->putObject(['Bucket' => 'bucket', 'Key' => 'key', 'Body' => 'contents'])->resolve();

        $this->assertCount(2, $this->bodies);
    }

    public function testStillRetriesServerErrors(): void
    {
        $client = $this->createClient([$this->errorResponse(500, 'InternalError'), new MockResponse('', ['http_code' => 200])]);

        $client->putObject(['Bucket' => 'bucket', 'Key' => 'key', 'Body' => 'contents'])->resolve();

        $this->assertCount(2, $this->bodies);
    }

    public function testGivesUpAfterTheMaximumRetries(): void
    {
        $client = $this->createClient([
            $this->errorResponse(400, 'RequestTimeout'),
            $this->errorResponse(400, 'RequestTimeout'),
            $this->errorResponse(400, 'RequestTimeout'),
            $this->errorResponse(400, 'RequestTimeout'),
        ]);

        try {
            $client->putObject(['Bucket' => 'bucket', 'Key' => 'key', 'Body' => 'contents'])->resolve();
            $this->fail('ClientException expected');
        } catch (ClientException) {
        }

        $this->assertCount(4, $this->bodies);
    }

    private function errorResponse(int $statusCode, string $code): MockResponse
    {
        return new MockResponse(
            sprintf('<Error><Code>%s</Code><Message>Your socket connection to the server was not read from or written to within the timeout period.</Message></Error>', $code),
            ['http_code' => $statusCode],
        );
    }

    /**
     * @param list<MockResponse> $responses
     */
    private function createClient(array $responses): S3Client
    {
        $mockClient = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): MockResponse {
            $this->bodies[] = $this->body($options['body'] ?? '');

            $response = array_shift($responses);

            $this->assertInstanceOf(MockResponse::class, $response);

            return $response;
        });

        $httpClient = new RetryableHttpClient($mockClient, new OvhRetryStrategy(OvhRetryStrategy::DEFAULT_RETRY_STATUS_CODES, 0), 3);

        return (new OvhS3ClientFactory('http://s3.test', 'gra', 'access', 'secret', $httpClient))->create();
    }

    private function body(mixed $body): string
    {
        if (is_string($body)) {
            return $body;
        }

        if (is_resource($body)) {
            return (string) stream_get_contents($body);
        }

        if ($body instanceof \Closure) {
            $contents = '';

            while ('' !== $chunk = (string) $body(16372)) {
                $contents .= $chunk;
            }

            return $contents;
        }

        return '';
    }
}
