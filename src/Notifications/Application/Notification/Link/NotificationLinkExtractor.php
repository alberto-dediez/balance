<?php

declare(strict_types=1);

namespace App\Notifications\Application\Notification\Link;

final class NotificationLinkExtractor
{
    public function extract(string $body, string $host): ?string
    {
        if (1 !== preg_match('/<a\b[^>]*?(?<![\w:-])href\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $body, $matches)) {
            return null;
        }

        $href = trim(html_entity_decode('' !== $matches[1] ? $matches[1] : ($matches[2] ?? ''), ENT_QUOTES | ENT_HTML5));

        if ('' === $href || 1 === preg_match('/[\x00-\x20\x7F\\\\]/', $href)) {
            return null;
        }

        if (str_starts_with($href, '/')) {
            return '/' === ($href[1] ?? '') ? null : $href;
        }

        $parts = parse_url($href);

        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        if (!in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return null;
        }

        if ('' === $host || 0 !== strcasecmp($parts['host'], $host)) {
            return null;
        }

        return $href;
    }
}
