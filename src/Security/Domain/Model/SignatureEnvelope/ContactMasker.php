<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

class ContactMasker
{
    public static function maskEmail(string $email): string
    {
        $parts = explode('@', $email, 2);
        $local = $parts[0];
        $domain = $parts[1] ?? '';
        $masked = substr($local, 0, 1) . str_repeat('*', max(0, strlen($local) - 1));

        return $masked . '@' . $domain;
    }

    public static function maskPhone(string $phone): string
    {
        $len = strlen($phone);

        return str_repeat('*', max(0, $len - 3)) . substr($phone, -3);
    }
}
