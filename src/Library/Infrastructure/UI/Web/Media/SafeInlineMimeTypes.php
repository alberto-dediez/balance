<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\UI\Web\Media;

final class SafeInlineMimeTypes
{
    public const array INLINE = [
        'image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/avif', 'image/bmp',
        'application/pdf',
        'video/mp4', 'video/webm', 'video/ogg',
        'audio/mpeg', 'audio/ogg', 'audio/wav', 'audio/webm',
        'text/plain',
    ];

    public static function allows(string $mimeType): bool
    {
        $essence = strtolower(trim((string) strtok($mimeType, ';')));

        return in_array($essence, self::INLINE, true);
    }
}
