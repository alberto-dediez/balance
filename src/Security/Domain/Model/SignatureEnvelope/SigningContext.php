<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

class SigningContext
{
    private const IP_MAX_LENGTH = 45;
    private const USER_AGENT_MAX_LENGTH = 512;
    private const ACCEPT_LANGUAGE_MAX_LENGTH = 255;

    private readonly string $ip;
    private readonly string $userAgent;
    private readonly string $acceptLanguage;

    public function __construct(
        string $ip = '',
        string $userAgent = '',
        string $acceptLanguage = '',
    ) {
        $this->ip = mb_substr($ip, 0, self::IP_MAX_LENGTH);
        $this->userAgent = mb_substr($userAgent, 0, self::USER_AGENT_MAX_LENGTH);
        $this->acceptLanguage = mb_substr($acceptLanguage, 0, self::ACCEPT_LANGUAGE_MAX_LENGTH);
    }

    public function ip(): string
    {
        return $this->ip;
    }

    public function userAgent(): string
    {
        return $this->userAgent;
    }

    public function acceptLanguage(): string
    {
        return $this->acceptLanguage;
    }
}
