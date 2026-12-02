<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\UI\Web\Media;

use App\Library\Application\Media\Download\DownloadMediaResponse;
use App\Shared\Infrastructure\UI\Web\Download\ContentDisposition;
use Symfony\Component\HttpFoundation\StreamedResponse;

trait StreamMediaTrait
{
    private function streamFile(DownloadMediaResponse $response, bool $asAttachment): StreamedResponse
    {
        $stream = $response->stream;

        $streamedResponse = new StreamedResponse(static function () use ($stream): void {
            $output = fopen('php://output', 'wb');

            if (false !== $output) {
                stream_copy_to_stream($stream, $output);
                fclose($output);
            }

            fclose($stream);
        });

        $inline = !$asAttachment && SafeInlineMimeTypes::allows($response->mimeType);

        $streamedResponse->headers->set('Content-Type', $response->mimeType);
        $streamedResponse->headers->set(
            'Content-Disposition',
            $inline
                ? ContentDisposition::inline($response->fileName)
                : ContentDisposition::attachment($response->fileName),
        );
        $streamedResponse->headers->set('X-Content-Type-Options', 'nosniff');
        $streamedResponse->headers->set(
            'Content-Security-Policy',
            'application/pdf' === strtolower(trim((string) strtok($response->mimeType, ';')))
                ? "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; object-src 'self'"
                : "default-src 'none'; img-src 'self' data:; media-src 'self'; style-src 'unsafe-inline'; sandbox",
        );

        return $streamedResponse;
    }
}
