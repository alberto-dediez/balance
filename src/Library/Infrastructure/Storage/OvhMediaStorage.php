<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Storage;

use App\Library\Domain\Model\Media\MediaId;
use App\Library\Domain\Model\Media\MediaPath;
use App\Library\Domain\Model\Media\MediaStorage;
use App\Library\Domain\Model\Media\NotStoredMediaException;
use App\Security\Domain\Model\Account\AccountId;
use AsyncAws\Core\Exception\Exception;
use AsyncAws\Core\Waiter;
use AsyncAws\S3\S3Client;
use Symfony\Component\DependencyInjection\Attribute\When;

#[When(env: 'dev')]
#[When(env: 'prod')]
class OvhMediaStorage implements MediaStorage
{
    private const int MULTIPART_THRESHOLD = 104857600;
    private const int PART_SIZE = 67108864;
    private const int PART_ATTEMPTS = 3;
    private const int RETRY_DELAY_MILLISECONDS = 1000;

    public function __construct(
        private readonly S3Client $client,
        private readonly string $bucket,
        private readonly string $prefix,
        private readonly int $multipartThreshold = self::MULTIPART_THRESHOLD,
        private readonly int $partSize = self::PART_SIZE,
        private readonly int $partAttempts = self::PART_ATTEMPTS,
        private readonly int $retryDelayMilliseconds = self::RETRY_DELAY_MILLISECONDS,
    ) {}

    public function store(MediaId $mediaId, ?AccountId $accountId, string $extension, string $localPath): string
    {
        $path = MediaPath::from($mediaId, $accountId, $extension);

        $this->write($path, $localPath);

        return $path;
    }

    public function write(string $path, string $localPath): void
    {
        $stream = @fopen($localPath, 'rb');

        if (false === $stream) {
            throw new NotStoredMediaException(sprintf('Unable to store media file at "%s"', $path));
        }

        $size = (int) filesize($localPath);

        try {
            if ($size > $this->multipartThreshold) {
                $this->putInParts($path, $stream, $localPath);
            } else {
                $this->client->putObject([
                    'Bucket' => $this->bucket,
                    'Key' => $this->key($path),
                    'Body' => $stream,
                    'ContentLength' => $size,
                    'ContentType' => $this->mimeType($localPath),
                ])->resolve();
            }
        } catch (Exception $exception) {
            throw new NotStoredMediaException(sprintf('Unable to store media file at "%s"', $path), 0, $exception);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function read(string $path): mixed
    {
        try {
            return $this->client->getObject([
                'Bucket' => $this->bucket,
                'Key' => $this->key($path),
            ])->getBody()->getContentAsResource();
        } catch (Exception $exception) {
            throw new NotStoredMediaException(sprintf('Unable to read media file "%s"', $path), 0, $exception);
        }
    }

    public function delete(string $path): void
    {
        if ('' === $path) {
            return;
        }

        try {
            $this->client->deleteObject([
                'Bucket' => $this->bucket,
                'Key' => $this->key($path),
            ])->resolve();
        } catch (Exception $exception) {
            throw new NotStoredMediaException(sprintf('Unable to delete media file "%s"', $path), 0, $exception);
        }
    }

    public function exists(string $path): bool
    {
        if ('' === $path) {
            return false;
        }

        try {
            $state = $this->client->objectExists([
                'Bucket' => $this->bucket,
                'Key' => $this->key($path),
            ])->getState();
        } catch (Exception $exception) {
            throw new NotStoredMediaException(sprintf('Unable to check media file "%s"', $path), 0, $exception);
        }

        if (Waiter::STATE_FAILURE === $state) {
            throw new NotStoredMediaException(sprintf('Unable to check media file "%s"', $path));
        }

        return Waiter::STATE_SUCCESS === $state;
    }

    /**
     * @param resource $stream
     */
    private function putInParts(string $path, mixed $stream, string $localPath): void
    {
        $uploadId = $this->client->createMultipartUpload([
            'Bucket' => $this->bucket,
            'Key' => $this->key($path),
            'ContentType' => $this->mimeType($localPath),
        ])->getUploadId();

        if (null === $uploadId || '' === $uploadId) {
            throw new NotStoredMediaException(sprintf('Unable to store media file at "%s"', $path));
        }

        try {
            $parts = [];
            $partNumber = 1;

            while ('' !== $body = $this->readPart($stream)) {
                $etag = $this->uploadPart($path, $uploadId, $partNumber, $body);

                $parts[] = ['ETag' => $etag, 'PartNumber' => $partNumber];
                ++$partNumber;
            }

            $etag = $this->client->completeMultipartUpload([
                'Bucket' => $this->bucket,
                'Key' => $this->key($path),
                'UploadId' => $uploadId,
                'MultipartUpload' => ['Parts' => $parts],
            ])->getEtag();

            if (null === $etag || '' === $etag) {
                throw new NotStoredMediaException(sprintf('Unable to store media file at "%s"', $path));
            }
        } catch (\Throwable $exception) {
            $this->abort($path, $uploadId);

            if ($exception instanceof NotStoredMediaException) {
                throw $exception;
            }

            throw new NotStoredMediaException(sprintf('Unable to store media file at "%s"', $path), 0, $exception);
        }
    }

    private function uploadPart(string $path, string $uploadId, int $partNumber, string $body): string
    {
        $attempts = max(1, $this->partAttempts);
        $lastException = null;

        for ($attempt = 1; $attempt <= $attempts; ++$attempt) {
            if ($attempt > 1 && $this->retryDelayMilliseconds > 0) {
                usleep($this->retryDelayMilliseconds * 1000 * 2 ** ($attempt - 2));
            }

            try {
                $etag = $this->client->uploadPart([
                    'Bucket' => $this->bucket,
                    'Key' => $this->key($path),
                    'PartNumber' => $partNumber,
                    'UploadId' => $uploadId,
                    'Body' => $body,
                    'ContentLength' => strlen($body),
                ])->getEtag();
            } catch (Exception $exception) {
                $lastException = $exception;

                continue;
            }

            if (null !== $etag && '' !== $etag) {
                return $etag;
            }

            $lastException = null;
        }

        throw new NotStoredMediaException(sprintf('Unable to store media file at "%s"', $path), 0, $lastException);
    }

    /**
     * @param resource $stream
     */
    private function readPart(mixed $stream): string
    {
        $buffer = '';

        while (strlen($buffer) < $this->partSize && !feof($stream)) {
            $chunk = fread($stream, max(1, $this->partSize - strlen($buffer)));

            if (false === $chunk) {
                throw new NotStoredMediaException('Unable to read the local file');
            }

            $buffer .= $chunk;
        }

        return $buffer;
    }

    private function abort(string $path, string $uploadId): void
    {
        try {
            $this->client->abortMultipartUpload([
                'Bucket' => $this->bucket,
                'Key' => $this->key($path),
                'UploadId' => $uploadId,
            ])->resolve();
        } catch (Exception) {
        }
    }

    private function key(string $path): string
    {
        $prefix = trim($this->prefix, '/');

        return '' === $prefix ? ltrim($path, '/') : $prefix . '/' . ltrim($path, '/');
    }

    private function mimeType(string $localPath): string
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);

        $mimeType = false === $finfo ? false : @finfo_file($finfo, $localPath);

        return is_string($mimeType) && '' !== $mimeType ? $mimeType : 'application/octet-stream';
    }
}
