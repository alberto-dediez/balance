<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Notification;

use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeCompleted;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeOtpRequested;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeSignerNotified;
use App\Security\Domain\Model\SignatureRequest\NotificationChannel;
use App\Security\Domain\Model\SignatureRequest\Signer;
use App\Shared\Domain\Event\DomainEvent;
use App\Shared\Domain\Event\DomainEventSubscriber;
use App\Shared\Domain\Event\RegisterTrait;
use App\Shared\Domain\Model\Email\EmailRecipient;
use App\Shared\Domain\Model\Email\EmailSender;
use App\Shared\Domain\Model\Sms\SmsSender;
use App\Shared\Domain\Model\WhatsApp\WhatsAppSender;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;

class SignatureEnvelopeNotifier implements DomainEventSubscriber
{
    use RegisterTrait;

    public function __construct(
        private EmailSender $emailSender,
        private SmsSender $smsSender,
        private WhatsAppSender $whatsAppSender,
        private TranslatorInterface $translator,
        private LocaleSwitcher $localeSwitcher,
        private UrlGeneratorInterface $urlGenerator,
    ) {
        $this->register();
    }

    public function handle(DomainEvent $event): void
    {
        if (!$this->isSubscribedTo($event)) {
            throw new \RuntimeException('Incorrect event!');
        }

        match (true) {
            $event instanceof SignatureEnvelopeSignerNotified => $this->notifySigningLink($event),
            $event instanceof SignatureEnvelopeCompleted => $this->notifyCompleted($event),
            $event instanceof SignatureEnvelopeOtpRequested => $this->notifyOtp($event),
            default => null,
        };
    }

    public function isSubscribedTo(DomainEvent $event): bool
    {
        return $event instanceof SignatureEnvelopeSignerNotified
            || $event instanceof SignatureEnvelopeCompleted
            || $event instanceof SignatureEnvelopeOtpRequested;
    }

    private function notifySigningLink(SignatureEnvelopeSignerNotified $event): void
    {
        $plainToken = $event->token()->plainValue();

        if ('' === $plainToken) {
            return;
        }

        $signer = $event->signer();

        $this->localeSwitcher->runWithLocale(
            $signer->locale()->value,
            function () use ($event, $signer, $plainToken): void {
                $signingUrl = $this->urlGenerator->generate(
                    'public_signing_view',
                    ['token' => $plainToken, '_locale' => $signer->locale()->value],
                    UrlGeneratorInterface::ABSOLUTE_URL,
                );

                $this->send(
                    $signer,
                    $this->translator->trans('Firma el documento aquí: {url}', ['{url}' => $signingUrl]),
                    $this->translator->trans('Solicitud de firma de documento'),
                    '@security/public/sign/request.email.html.twig',
                    [
                        'signerName' => $signer->name(),
                        'signingUrl' => $signingUrl,
                        'expiresAt' => $event->expiresAt(),
                    ],
                );
            },
        );
    }

    private function notifyCompleted(SignatureEnvelopeCompleted $event): void
    {
        foreach ($event->recipients() as $recipient) {
            $signer = $recipient['signer'];
            $plainToken = $recipient['token']->plainValue();

            if ('' === $plainToken) {
                continue;
            }

            $this->localeSwitcher->runWithLocale(
                $signer->locale()->value,
                function () use ($event, $signer, $plainToken): void {
                    $documentsUrl = $this->urlGenerator->generate(
                        'public_signing_documents',
                        ['token' => $plainToken, '_locale' => $signer->locale()->value],
                        UrlGeneratorInterface::ABSOLUTE_URL,
                    );

                    $this->send(
                        $signer,
                        $this->translator->trans('Documento firmado por todas las partes. Descárgalo aquí: {url}', ['{url}' => $documentsUrl]),
                        $this->translator->trans('Documento firmado por todas las partes'),
                        '@security/public/signing/completed.email.html.twig',
                        [
                            'signerName' => $signer->name(),
                            'documentsUrl' => $documentsUrl,
                            'documentFilename' => $event->documentFilename(),
                        ],
                    );
                },
            );
        }
    }

    private function notifyOtp(SignatureEnvelopeOtpRequested $event): void
    {
        $plainCode = $event->otpChallenge()->plainCode();
        $destination = $event->actualDestination();

        if ('' === $plainCode || '' === $destination) {
            return;
        }

        if (NotificationChannel::Sms === $event->notificationChannel() || NotificationChannel::Whatsapp === $event->notificationChannel()) {
            $body = $this->translator->trans(
                'Tu código de verificación es: {code}. Válido durante 15 minutos.',
                ['{code}' => $plainCode],
            );

            if (NotificationChannel::Sms === $event->notificationChannel()) {
                ($this->smsSender)($destination, $body);
            } else {
                ($this->whatsAppSender)($destination, $body);
            }

            return;
        }

        ($this->emailSender)(
            recipient: new EmailRecipient(name: $destination, email: $destination),
            subject: $this->translator->trans('Código de verificación'),
            template: '@security/public/sign/otp-email.html.twig',
            params: [
                'otpCode' => $plainCode,
                'expiresAt' => $event->expiresAt(),
            ],
        );
    }

    /** @param array<string, mixed> $params */
    private function send(Signer $signer, string $shortMessage, string $subject, string $template, array $params): void
    {
        if (NotificationChannel::Sms === $signer->notificationChannel()) {
            if (null !== $signer->phone()) {
                ($this->smsSender)($signer->phone(), $shortMessage);
            }

            return;
        }

        if (NotificationChannel::Whatsapp === $signer->notificationChannel()) {
            if (null !== $signer->phone()) {
                ($this->whatsAppSender)($signer->phone(), $shortMessage);
            }

            return;
        }

        if (null === $signer->email()) {
            return;
        }

        ($this->emailSender)(
            recipient: new EmailRecipient(name: $signer->name(), email: $signer->email()),
            subject: $subject,
            template: $template,
            params: $params,
        );
    }
}
