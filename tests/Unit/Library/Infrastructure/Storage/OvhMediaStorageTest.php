<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\Storage;

use App\Library\Domain\Model\Media\MediaId;
use App\Library\Domain\Model\Media\NotStoredMediaException;
use App\Library\Infrastructure\Storage\OvhMediaStorage;
use App\Shared\Infrastructure\Storage\Ovh\OvhS3ClientFactory;
use App\Tests\Unit\Library\Domain\Model\Media\MediaStorageMother;
use AsyncAws\Core\Exception\Exception;
use AsyncAws\Core\Exception\Http\ClientException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class OvhMediaStorageTest extends TestCase
{
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    /**
     * @var list<array{method: string, url: string, headers: array<string, string>, body: string}>
     */
    private array $requests = [];

    /**
     * @var list<MockResponse>
     */
    private array $responses = [];

    protected function setUp(): void
    {
        $this->requests = [];
        $this->responses = [];
    }

    public function testStore(): void
    {
        $this->responses[] = new MockResponse('', ['http_code' => 200]);

        $mediaId = MediaId::generate();
        $contents = (string) base64_decode(self::PNG);

        $path = $this->createSUT()->store($mediaId, null, 'png', MediaStorageMother::localFile($contents));

        $this->assertSame(sprintf('shared/%s.png', (string) $mediaId), $path);
        $this->assertCount(1, $this->requests);
        $this->assertSame('PUT', $this->requests[0]['method']);
        $this->assertSame(sprintf('http://s3.test/bucket/library/shared/%s.png', (string) $mediaId), $this->requests[0]['url']);
        $this->assertSame('image/png', $this->requests[0]['headers']['content-type']);
        $this->assertSame($contents, $this->requests[0]['body']);
    }

    public function testRead(): void
    {
        $this->responses[] = new MockResponse('hola', ['http_code' => 200]);

        $stream = $this->createSUT()->read('shared/file.txt');

        $this->assertSame('stream', get_resource_type($stream));
        $this->assertSame('hola', stream_get_contents($stream));
        $this->assertSame('GET', $this->requests[0]['method']);
        $this->assertSame('http://s3.test/bucket/library/shared/file.txt', $this->requests[0]['url']);

        fclose($stream);
    }

    public function testExists(): void
    {
        $this->responses[] = new MockResponse('', ['http_code' => 200]);

        $this->assertTrue($this->createSUT()->exists('shared/file.txt'));
        $this->assertSame('HEAD', $this->requests[0]['method']);
        $this->assertSame('http://s3.test/bucket/library/shared/file.txt', $this->requests[0]['url']);
    }

    public function testNotExists(): void
    {
        $this->responses[] = new MockResponse('', ['http_code' => 404]);

        $this->assertFalse($this->createSUT()->exists('shared/file.txt'));
    }

    public function testExistsFailure(): void
    {
        $this->expectException(NotStoredMediaException::class);

        $this->responses[] = new MockResponse('', ['http_code' => 403]);

        $this->createSUT()->exists('shared/file.txt');
    }

    public function testExistsNetworkFailure(): void
    {
        $this->expectException(NotStoredMediaException::class);

        $this->responses[] = new MockResponse('', ['error' => 'Connection refused']);

        $this->createSUT()->exists('shared/file.txt');
    }

    public function testDelete(): void
    {
        $this->responses[] = new MockResponse('', ['http_code' => 204]);

        $this->createSUT()->delete('shared/file.txt');

        $this->assertSame('DELETE', $this->requests[0]['method']);
        $this->assertSame('http://s3.test/bucket/library/shared/file.txt', $this->requests[0]['url']);
    }

    public function testWriteFailure(): void
    {
        $this->expectException(NotStoredMediaException::class);

        $this->responses[] = new MockResponse('', ['http_code' => 403]);

        $this->createSUT()->write('shared/file.txt', MediaStorageMother::localFile());
    }

    public function testReadFailure(): void
    {
        $this->expectException(NotStoredMediaException::class);

        $this->responses[] = new MockResponse('', ['http_code' => 404]);

        $this->createSUT()->read('shared/file.txt');
    }

    public function testEmptyPrefix(): void
    {
        $this->responses[] = new MockResponse('', ['http_code' => 200]);

        $mediaId = MediaId::generate();

        $this->createSUT('')->store($mediaId, null, 'png', MediaStorageMother::localFile());

        $this->assertSame(sprintf('http://s3.test/bucket/shared/%s.png', (string) $mediaId), $this->requests[0]['url']);
    }

    public function testPrefixWithTrailingSlash(): void
    {
        $this->responses[] = new MockResponse('', ['http_code' => 200]);

        $mediaId = MediaId::generate();

        $this->createSUT('library/')->store($mediaId, null, 'png', MediaStorageMother::localFile());

        $this->assertSame(sprintf('http://s3.test/bucket/library/shared/%s.png', (string) $mediaId), $this->requests[0]['url']);
    }

    public function testWriteFileAtThresholdUsesSinglePut(): void
    {
        $this->responses[] = new MockResponse('', ['http_code' => 200]);

        $localPath = MediaStorageMother::localFile('abcdefghij');

        $this->createSUT(multipartThreshold: 10, partSize: 8)->write('shared/file.bin', $localPath);

        $this->assertCount(1, $this->requests);
        $this->assertSame('PUT', $this->requests[0]['method']);
        $this->assertSame('http://s3.test/bucket/library/shared/file.bin', $this->requests[0]['url']);
        $this->assertStringNotContainsString('uploads', $this->requests[0]['url']);
        $this->assertSame('abcdefghij', $this->requests[0]['body']);
        $this->assertSame($this->mimeType($localPath), $this->requests[0]['headers']['content-type']);
    }

    public function testWriteLargeFileUploadsInParts(): void
    {
        $this->responses[] = $this->initiateResponse();
        $this->responses[] = new MockResponse('', ['http_code' => 200, 'response_headers' => ['ETag' => '"e1"']]);
        $this->responses[] = new MockResponse('', ['http_code' => 200, 'response_headers' => ['ETag' => '"e2"']]);
        $this->responses[] = new MockResponse('', ['http_code' => 200, 'response_headers' => ['ETag' => '"e3"']]);
        $this->responses[] = new MockResponse('<CompleteMultipartUploadResult><ETag>"final"</ETag></CompleteMultipartUploadResult>', ['http_code' => 200]);

        $contents = 'abcdefghijklmnopqrst';
        $localPath = MediaStorageMother::localFile($contents);

        $this->createSUT(multipartThreshold: 10, partSize: 8)->write('shared/file.bin', $localPath);

        $this->assertCount(5, $this->requests);

        $this->assertSame('POST', $this->requests[0]['method']);
        $this->assertStringStartsWith('http://s3.test/bucket/library/shared/file.bin?uploads', $this->requests[0]['url']);
        $this->assertSame($this->mimeType(MediaStorageMother::localFile($contents)), $this->requests[0]['headers']['content-type']);

        foreach (['abcdefgh', 'ijklmnop', 'qrst'] as $index => $body) {
            $request = $this->requests[$index + 1];

            $this->assertSame('PUT', $request['method']);
            $this->assertStringContainsString(sprintf('partNumber=%d', $index + 1), $request['url']);
            $this->assertStringContainsString('uploadId=upload-1', $request['url']);
            $this->assertSame($body, $request['body']);
        }

        $this->assertSame('POST', $this->requests[4]['method']);
        $this->assertStringContainsString('uploadId=upload-1', $this->requests[4]['url']);
        $this->assertStringContainsString('<PartNumber>1</PartNumber>', $this->requests[4]['body']);
        $this->assertStringContainsString('"e1"', $this->requests[4]['body']);
        $this->assertStringContainsString('<PartNumber>3</PartNumber>', $this->requests[4]['body']);
        $this->assertStringContainsString('"e3"', $this->requests[4]['body']);
    }

    public function testPartFailureAbortsUpload(): void
    {
        $this->responses[] = $this->initiateResponse();
        $this->responses[] = new MockResponse('', ['http_code' => 200, 'response_headers' => ['ETag' => '"e1"']]);
        $this->responses[] = new MockResponse('', ['http_code' => 403]);
        $this->responses[] = new MockResponse('', ['http_code' => 204]);

        try {
            $this->createSUT(multipartThreshold: 10, partSize: 8, partAttempts: 1)->write('shared/file.bin', MediaStorageMother::localFile('abcdefghijklmnopqrst'));
            $this->fail('NotStoredMediaException expected');
        } catch (NotStoredMediaException) {
        }

        $this->assertSame(['POST', 'PUT', 'PUT', 'DELETE'], array_column($this->requests, 'method'));
        $this->assertStringContainsString('uploadId=upload-1', $this->requests[3]['url']);
    }

    public function testPartFailureIsRetried(): void
    {
        $this->responses[] = $this->initiateResponse();
        $this->responses[] = new MockResponse('', ['http_code' => 200, 'response_headers' => ['ETag' => '"e1"']]);
        $this->responses[] = new MockResponse('<Error><Code>RequestTimeout</Code><Message>Your socket connection to the server was not read from or written to within the timeout period.</Message></Error>', ['http_code' => 400]);
        $this->responses[] = new MockResponse('', ['http_code' => 200, 'response_headers' => ['ETag' => '"e2"']]);
        $this->responses[] = new MockResponse('', ['http_code' => 200, 'response_headers' => ['ETag' => '"e3"']]);
        $this->responses[] = new MockResponse('<CompleteMultipartUploadResult><ETag>"final"</ETag></CompleteMultipartUploadResult>', ['http_code' => 200]);

        $this->createSUT(multipartThreshold: 10, partSize: 8)->write('shared/file.bin', MediaStorageMother::localFile('abcdefghijklmnopqrst'));

        $this->assertSame(['POST', 'PUT', 'PUT', 'PUT', 'PUT', 'POST'], array_column($this->requests, 'method'));

        foreach ([2, 3] as $index) {
            $this->assertStringContainsString('partNumber=2', $this->requests[$index]['url']);
            $this->assertSame('ijklmnop', $this->requests[$index]['body']);
        }

        $this->assertStringContainsString('"e1"', $this->requests[5]['body']);
        $this->assertStringContainsString('"e2"', $this->requests[5]['body']);
        $this->assertStringContainsString('"e3"', $this->requests[5]['body']);
    }

    public function testPartWithoutEtagIsRetried(): void
    {
        $this->responses[] = $this->initiateResponse();
        $this->responses[] = new MockResponse('', ['http_code' => 200, 'response_headers' => ['ETag' => '"e1"']]);
        $this->responses[] = new MockResponse('', ['http_code' => 200]);
        $this->responses[] = new MockResponse('', ['http_code' => 200, 'response_headers' => ['ETag' => '"e2"']]);
        $this->responses[] = new MockResponse('', ['http_code' => 200, 'response_headers' => ['ETag' => '"e3"']]);
        $this->responses[] = new MockResponse('<CompleteMultipartUploadResult><ETag>"final"</ETag></CompleteMultipartUploadResult>', ['http_code' => 200]);

        $this->createSUT(multipartThreshold: 10, partSize: 8)->write('shared/file.bin', MediaStorageMother::localFile('abcdefghijklmnopqrst'));

        $this->assertSame(['POST', 'PUT', 'PUT', 'PUT', 'PUT', 'POST'], array_column($this->requests, 'method'));
        $this->assertStringContainsString('partNumber=2', $this->requests[3]['url']);
        $this->assertStringContainsString('"e2"', $this->requests[5]['body']);
    }

    public function testPartFailureAbortsAfterTheLastAttempt(): void
    {
        $this->responses[] = $this->initiateResponse();
        $this->responses[] = new MockResponse('', ['http_code' => 200, 'response_headers' => ['ETag' => '"e1"']]);
        $this->responses[] = new MockResponse('', ['http_code' => 403]);
        $this->responses[] = new MockResponse('', ['http_code' => 403]);
        $this->responses[] = new MockResponse('', ['http_code' => 403]);
        $this->responses[] = new MockResponse('', ['http_code' => 204]);

        try {
            $this->createSUT(multipartThreshold: 10, partSize: 8)->write('shared/file.bin', MediaStorageMother::localFile('abcdefghijklmnopqrst'));
            $this->fail('NotStoredMediaException expected');
        } catch (NotStoredMediaException $exception) {
            $this->assertSame('Unable to store media file at "shared/file.bin"', $exception->getMessage());
            $this->assertInstanceOf(Exception::class, $exception->getPrevious());
        }

        $this->assertSame(['POST', 'PUT', 'PUT', 'PUT', 'PUT', 'DELETE'], array_column($this->requests, 'method'));
        $this->assertStringContainsString('uploadId=upload-1', $this->requests[5]['url']);
    }

    public function testPartWithoutEtagOnEveryAttemptAborts(): void
    {
        $this->responses[] = $this->initiateResponse();
        $this->responses[] = new MockResponse('', ['http_code' => 200]);
        $this->responses[] = new MockResponse('', ['http_code' => 200]);
        $this->responses[] = new MockResponse('', ['http_code' => 200]);
        $this->responses[] = new MockResponse('', ['http_code' => 204]);

        try {
            $this->createSUT(multipartThreshold: 10, partSize: 8)->write('shared/file.bin', MediaStorageMother::localFile('abcdefghijklmnopqrst'));
            $this->fail('NotStoredMediaException expected');
        } catch (NotStoredMediaException $exception) {
            $this->assertNull($exception->getPrevious());
        }

        $this->assertSame(['POST', 'PUT', 'PUT', 'PUT', 'DELETE'], array_column($this->requests, 'method'));
    }

    public function testInitiateFailureIsNotRetried(): void
    {
        $this->responses[] = new MockResponse('', ['http_code' => 403]);

        try {
            $this->createSUT(multipartThreshold: 10, partSize: 8)->write('shared/file.bin', MediaStorageMother::localFile('abcdefghijklmnopqrst'));
            $this->fail('NotStoredMediaException expected');
        } catch (NotStoredMediaException) {
        }

        $this->assertSame(['POST'], array_column($this->requests, 'method'));
    }

    public function testCompleteFailureAbortsUpload(): void
    {
        $this->responses[] = $this->initiateResponse();
        $this->responses[] = new MockResponse('', ['http_code' => 200, 'response_headers' => ['ETag' => '"e1"']]);
        $this->responses[] = new MockResponse('', ['http_code' => 200, 'response_headers' => ['ETag' => '"e2"']]);
        $this->responses[] = new MockResponse('', ['http_code' => 200, 'response_headers' => ['ETag' => '"e3"']]);
        $this->responses[] = new MockResponse('<Error><Code>InternalError</Code><Message>We encountered an internal error.</Message></Error>', ['http_code' => 500]);
        $this->responses[] = new MockResponse('', ['http_code' => 204]);

        try {
            $this->createSUT(multipartThreshold: 10, partSize: 8)->write('shared/file.bin', MediaStorageMother::localFile('abcdefghijklmnopqrst'));
            $this->fail('NotStoredMediaException expected');
        } catch (NotStoredMediaException) {
        }

        $this->assertCount(6, $this->requests);
        $this->assertSame('POST', $this->requests[4]['method']);
        $this->assertSame('DELETE', $this->requests[5]['method']);
        $this->assertStringContainsString('uploadId=upload-1', $this->requests[5]['url']);
    }

    public function testCompleteHttp200ErrorAbortsUpload(): void
    {
        $this->responses[] = $this->initiateResponse();
        $this->responses[] = new MockResponse('', ['http_code' => 200, 'response_headers' => ['ETag' => '"e1"']]);
        $this->responses[] = new MockResponse('', ['http_code' => 200, 'response_headers' => ['ETag' => '"e2"']]);
        $this->responses[] = new MockResponse('', ['http_code' => 200, 'response_headers' => ['ETag' => '"e3"']]);
        $this->responses[] = new MockResponse('<Error><Code>InternalError</Code><Message>We encountered an internal error.</Message></Error>', ['http_code' => 200]);
        $this->responses[] = new MockResponse('', ['http_code' => 204]);

        try {
            $this->createSUT(multipartThreshold: 10, partSize: 8)->write('shared/file.bin', MediaStorageMother::localFile('abcdefghijklmnopqrst'));
            $this->fail('NotStoredMediaException expected');
        } catch (NotStoredMediaException) {
        }

        $this->assertCount(6, $this->requests);
        $this->assertSame('POST', $this->requests[4]['method']);
        $this->assertSame('DELETE', $this->requests[5]['method']);
        $this->assertStringContainsString('uploadId=upload-1', $this->requests[5]['url']);
    }

    public function testAbortFailureStillThrowsNotStoredMediaException(): void
    {
        $this->responses[] = $this->initiateResponse();
        $this->responses[] = new MockResponse('', ['http_code' => 403]);
        $this->responses[] = new MockResponse('', ['http_code' => 500]);

        try {
            $this->createSUT(multipartThreshold: 10, partSize: 8, partAttempts: 1)->write('shared/file.bin', MediaStorageMother::localFile('abcdefghijklmnopqrst'));
            $this->fail('NotStoredMediaException expected');
        } catch (NotStoredMediaException $exception) {
            $this->assertInstanceOf(ClientException::class, $exception->getPrevious());
        }

        $this->assertCount(3, $this->requests);
        $this->assertSame('DELETE', $this->requests[2]['method']);
    }

    public function testMissingUploadIdThrowsWithoutAbort(): void
    {
        $this->responses[] = new MockResponse('<InitiateMultipartUploadResult><Bucket>bucket</Bucket><Key>library/shared/file.bin</Key></InitiateMultipartUploadResult>', ['http_code' => 200]);

        try {
            $this->createSUT(multipartThreshold: 10, partSize: 8)->write('shared/file.bin', MediaStorageMother::localFile('abcdefghijklmnopqrst'));
            $this->fail('NotStoredMediaException expected');
        } catch (NotStoredMediaException) {
        }

        $this->assertCount(1, $this->requests);
    }

    private function initiateResponse(): MockResponse
    {
        return new MockResponse('<InitiateMultipartUploadResult><Bucket>bucket</Bucket><Key>library/shared/file.bin</Key><UploadId>upload-1</UploadId></InitiateMultipartUploadResult>', ['http_code' => 200]);
    }

    private function mimeType(string $localPath): string
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);

        $mimeType = false === $finfo ? false : @finfo_file($finfo, $localPath);

        return is_string($mimeType) && '' !== $mimeType ? $mimeType : 'application/octet-stream';
    }

    private function createSUT(
        string $prefix = 'library',
        int $multipartThreshold = 104857600,
        int $partSize = 67108864,
        int $partAttempts = 3,
        int $retryDelayMilliseconds = 0,
    ): OvhMediaStorage {
        $httpClient = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $this->requests[] = [
                'method' => $method,
                'url' => $url,
                'headers' => $this->headers($options['headers'] ?? []),
                'body' => $this->body($options['body'] ?? ''),
            ];

            $response = array_shift($this->responses);

            $this->assertInstanceOf(MockResponse::class, $response);

            return $response;
        });

        $client = (new OvhS3ClientFactory('http://s3.test', 'gra', 'access', 'secret', $httpClient))->create();

        return new OvhMediaStorage($client, 'bucket', $prefix, $multipartThreshold, $partSize, $partAttempts, $retryDelayMilliseconds);
    }

    /**
     * @param array<array-key, mixed> $headers
     *
     * @return array<string, string>
     */
    private function headers(array $headers): array
    {
        $normalized = [];

        foreach ($headers as $header) {
            if (!is_string($header) || !str_contains($header, ':')) {
                continue;
            }

            [$name, $value] = explode(':', $header, 2);

            $normalized[strtolower(trim($name))] = trim($value);
        }

        return $normalized;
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
