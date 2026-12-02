<?php

declare(strict_types=1);

namespace App\Notifications\Infrastructure\Symfony\Twig;

use App\Notifications\Application\Notification\Link\NotificationLinkExtractor;
use App\Notifications\Domain\Model\Notification\Notification;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

class NotificationExtension extends AbstractExtension
{
    public function __construct(
        private readonly NotificationLinkExtractor $linkExtractor,
        private readonly RequestStack $requestStack,
    ) {}

    /**
     * @return TwigFilter[]
     */
    public function getFilters(): array
    {
        return [
            new TwigFilter('notification_link', $this->link(...)),
        ];
    }

    public function link(Notification $notification): ?string
    {
        return $this->linkExtractor->extract(
            $notification->body(),
            $this->requestStack->getCurrentRequest()?->getHost() ?? '',
        );
    }
}
