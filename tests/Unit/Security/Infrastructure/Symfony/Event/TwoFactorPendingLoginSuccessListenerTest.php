<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Infrastructure\Symfony\Event;

use App\Security\Domain\Model\User\TwoFactorMethod;
use App\Security\Domain\Model\User\User;
use App\Security\Infrastructure\Symfony\Event\TwoFactorPendingLoginSuccessListener;
use App\Security\Infrastructure\Symfony\Security\SecurityUser;
use App\Security\Infrastructure\Symfony\Security\SsoAuthenticator;
use App\Security\Infrastructure\Symfony\Security\TwoFactor\SsoBadge;
use App\Security\Infrastructure\Symfony\Security\TwoFactor\TwoFactorToken;
use App\Shared\Domain\Model\Locale\Locale;
use App\Shared\Domain\Model\Locale\LocaleGetter;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\RememberMeBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

class TwoFactorPendingLoginSuccessListenerTest extends TestCase
{
    protected function setUp(): void
    {
        LocaleGetter::setLocale(null);
    }

    protected function tearDown(): void
    {
        LocaleGetter::setLocale(null);
    }

    public function testRequestWithLocaleUsesTheCurrentLocale(): void
    {
        LocaleGetter::setLocale(Locale::French);
        $request = $this->request('/fr/login');
        $request->attributes->set('_locale', 'fr');
        $request->getSession()->set(SsoAuthenticator::LOCALE_SESSION_KEY, 'en');

        $this->assertRedirectsTo('/fr/login/2fa', $this->dispatch($request, $this->userPreferring(Locale::English)));
    }

    public function testSsoCallbackUsesTheLocaleTheFlowStartedFrom(): void
    {
        $request = $this->request('/login/sso/bioscore/callback');
        $request->getSession()->set(SsoAuthenticator::LOCALE_SESSION_KEY, 'en');

        $this->assertRedirectsTo('/en/login/2fa', $this->dispatch($request, $this->userPreferring(Locale::French)));
    }

    public function testSsoCallbackWithoutSessionLocaleUsesThePreferredLocale(): void
    {
        $this->assertRedirectsTo('/en/login/2fa', $this->dispatch($this->request('/login/sso/bioscore/callback'), $this->userPreferring(Locale::English)));
    }

    public function testSsoCallbackWithAnInvalidSessionLocaleUsesThePreferredLocale(): void
    {
        $request = $this->request('/login/sso/bioscore/callback');
        $request->getSession()->set(SsoAuthenticator::LOCALE_SESSION_KEY, 'xx');

        $this->assertRedirectsTo('/en/login/2fa', $this->dispatch($request, $this->userPreferring(Locale::English)));
    }

    public function testSsoCallbackWithoutAnyLocaleUsesTheDefaultLocale(): void
    {
        $user = UserMother::withTwoFactorMethod('user@dediez.software', TwoFactorMethod::Email);

        $this->assertRedirectsTo('/es/login/2fa', $this->dispatch($this->request('/login/sso/bioscore/callback'), $user));
    }

    public function testLoginWithoutPendingTwoFactorIsIgnored(): void
    {
        $user = new SecurityUser(UserMother::withTwoFactorMethod('user@dediez.software', TwoFactorMethod::Email));
        $event = new LoginSuccessEvent(
            $this->createStub(AuthenticatorInterface::class),
            $this->passport($user),
            new UsernamePasswordToken($user, 'main', $user->getRoles()),
            $this->request('/login/sso/bioscore/callback'),
            null,
            'main',
        );

        $this->createSUT()($event);

        $this->assertNull($event->getResponse());
    }

    private function dispatch(Request $request, User $domainUser): LoginSuccessEvent
    {
        $user = new SecurityUser($domainUser);
        $token = new TwoFactorToken(new UsernamePasswordToken($user, 'main', $user->getRoles()), 'main', true);
        $event = new LoginSuccessEvent($this->createStub(AuthenticatorInterface::class), $this->passport($user), $token, $request, null, 'main');

        $this->createSUT()($event);

        return $event;
    }

    private function assertRedirectsTo(string $url, LoginSuccessEvent $event): void
    {
        $response = $event->getResponse();

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertEquals($url, $response->getTargetUrl());
    }

    private function userPreferring(Locale $locale): User
    {
        $user = UserMother::withTwoFactorMethod('user@dediez.software', TwoFactorMethod::Email);
        $user->changePreferredLocale($locale);

        return $user;
    }

    private function passport(SecurityUser $user): SelfValidatingPassport
    {
        return new SelfValidatingPassport(new UserBadge($user->getUserIdentifier(), fn(): SecurityUser => $user), [(new RememberMeBadge())->enable(), new SsoBadge()]);
    }

    private function request(string $uri): Request
    {
        $request = Request::create($uri);
        $request->setSession(new Session(new MockArraySessionStorage()));

        return $request;
    }

    private function createSUT(): TwoFactorPendingLoginSuccessListener
    {
        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator
            ->method('generate')
            ->willReturnCallback(static fn(string $route, array $parameters = []): string => sprintf('/%s/login/2fa', $parameters['_locale'] ?? 'es'));

        return new TwoFactorPendingLoginSuccessListener($urlGenerator);
    }
}
