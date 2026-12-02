<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Infrastructure\Notification;

use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeId;
use App\Security\Domain\Model\SignatureRequest\NotificationChannel;
use App\Security\Domain\Model\SignatureRequest\OtpChallenge;
use App\Security\Domain\Model\SignatureRequest\Token;
use App\Security\Infrastructure\Notification\SignatureEnvelopeNotifier;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Shared\Domain\Model\Email\EmailRecipient;
use App\Shared\Infrastructure\Sms\InMemorySmsSender;
use App\Shared\Infrastructure\WhatsApp\InMemoryWhatsAppSender;
use App\Tests\Unit\Notifications\Application\Notification\Deliver\SpyEmailSender;
use App\Tests\Unit\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeMother;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Translation\LocaleSwitcher;

class SignatureEnvelopeNotifierTest extends TestCase
{
    private SpyEmailSender $emailSender;
    private InMemorySmsSender $smsSender;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();

        $this->emailSender = new SpyEmailSender();
        $this->smsSender = new InMemorySmsSender(new NullLogger());
        $translator = new IdentityTranslator();
        $routes = new RouteCollection();
        $routes->add('public_signing_view', new Route('/{_locale}/signing/{token}'));
        $routes->add('public_signing_documents', new Route('/{_locale}/signing/documents/{token}'));

        new SignatureEnvelopeNotifier(
            $this->emailSender,
            $this->smsSender,
            new InMemoryWhatsAppSender(new NullLogger()),
            $translator,
            new LocaleSwitcher('es', [$translator]),
            new UrlGenerator($routes, new RequestContext()),
        );
    }

    public function testSignerNotifiedSendsTheLinkToTheSignerOfTheEvent(): void
    {
        $envelope = SignatureEnvelopeMother::registered(2);
        $firstToken = SignatureEnvelopeMother::tokenFor($envelope);

        SignatureEnvelopeMother::signCurrent($envelope, nextTokenPlainValue: 'second-turn-token');

        $sent = $this->emailSender->sent();

        $this->assertCount(2, $sent);
        $this->assertSame('signer1@example.com', $sent[0]['recipient']->email);
        $this->assertStringContainsString('/es/signing/' . $firstToken, $this->param($sent[0], 'signingUrl'));
        $this->assertSame('signer2@example.com', $sent[1]['recipient']->email);
        $this->assertSame('@security/public/sign/request.email.html.twig', $sent[1]['template']);
        $this->assertStringContainsString('/es/signing/second-turn-token', $this->param($sent[1], 'signingUrl'));
    }

    public function testOtpRequestedSendsTheCode(): void
    {
        $envelope = SignatureEnvelopeMother::registered(1);
        $challenge = OtpChallenge::generate(SignatureEnvelopeMother::APP_SECRET);

        $envelope->sendOtp(
            Token::hashFor(SignatureEnvelopeMother::tokenFor($envelope), SignatureEnvelopeMother::APP_SECRET),
            $challenge,
            NotificationChannel::Email,
            SignatureEnvelopeMother::context(),
        );

        $sent = $this->emailSender->sent();
        $last = $sent[count($sent) - 1];

        $this->assertSame('@security/public/sign/otp-email.html.twig', $last['template']);
        $this->assertSame('signer1@example.com', $last['recipient']->email);
        $this->assertSame($challenge->plainCode(), $this->param($last, 'otpCode'));
    }

    public function testSmsChannelUsesTheSmsSender(): void
    {
        SignatureEnvelopeMother::from(id: (string) SignatureEnvelopeId::generate(), tokenPlainValue: 'sms-token', channel: NotificationChannel::Sms);

        $messages = $this->smsSender->getMessages();

        $this->assertCount(1, $messages);
        $this->assertSame('+34600000001', $messages[0]['to']);
        $this->assertStringContainsString('/es/signing/sms-token', $messages[0]['body']);
        $this->assertCount(0, $this->emailSender->sent());
    }

    public function testCompletedSendsADownloadLinkToEverySigner(): void
    {
        $envelope = SignatureEnvelopeMother::registered(2);
        SignatureEnvelopeMother::signAll($envelope);
        $before = count($this->emailSender->sent());

        SignatureEnvelopeMother::complete($envelope, downloadTokenPlainValues: [1 => 'download-1', 2 => 'download-2']);

        $sent = array_slice($this->emailSender->sent(), $before);

        $this->assertCount(2, $sent);
        $this->assertSame('@security/public/signing/completed.email.html.twig', $sent[0]['template']);
        $this->assertSame('Documento firmado por todas las partes', $sent[0]['subject']);
        $this->assertSame('signer1@example.com', $sent[0]['recipient']->email);
        $this->assertStringContainsString('/es/signing/documents/download-1', $this->param($sent[0], 'documentsUrl'));
        $this->assertSame('test.pdf', $this->param($sent[0], 'documentFilename'));
        $this->assertSame('signer2@example.com', $sent[1]['recipient']->email);
        $this->assertStringContainsString('/es/signing/documents/download-2', $this->param($sent[1], 'documentsUrl'));
    }

    /** @param array{recipient: EmailRecipient, subject: string, template: string, params: ?array<string, mixed>} $sent */
    private function param(array $sent, string $key): string
    {
        return (string) ($sent['params'][$key] ?? '');
    }
}
