<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\UI\Web\Public\SignatureEnvelope;

use App\Security\Application\SignatureEnvelope\SendOtp\SendEnvelopeOtpRequest;
use App\Security\Application\SignatureEnvelope\SendOtp\SendEnvelopeOtpService;
use App\Security\Application\SignatureEnvelope\VerifyOtp\VerifyEnvelopeOtpRequest;
use App\Security\Application\SignatureEnvelope\VerifyOtp\VerifyEnvelopeOtpService;
use App\Security\Domain\Model\SignatureEnvelope\SigningContext;
use App\Security\Domain\Model\SignatureRequest\SignatureTokenInvalidException;
use App\Security\Domain\Model\SignatureRequest\SigningWhileImpersonatingException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

class OtpController extends AbstractController
{
    public function __construct(
        private RateLimiterFactory $signatureTokenLimiter,
        private RateLimiterFactory $signatureOtpSignerLimiter,
    ) {}

    #[Route('/signing/{token}/otp', name: 'public_signing_otp', methods: ['GET'])]
    public function show(
        string $token,
        SendEnvelopeOtpService $sendOtp,
        Request $request,
    ): Response {
        $limiter = $this->signatureTokenLimiter->create($request->getClientIp() ?? 'unknown');

        if (!$limiter->consume(1)->isAccepted()) {
            return new Response('Demasiados intentos. Por favor espere.', Response::HTTP_TOO_MANY_REQUESTS);
        }

        try {
            $otpResponse = $sendOtp(new SendEnvelopeOtpRequest(tokenPlainValue: $token, context: $this->context($request)));
        } catch (SigningWhileImpersonatingException) {
            return $this->render('@security/public/sign/impersonating.html.twig', [], new Response('', Response::HTTP_FORBIDDEN));
        } catch (SignatureTokenInvalidException) {
            return $this->render('@security/public/signing/invalid.html.twig', [], new Response('', Response::HTTP_NOT_FOUND));
        }

        if ($otpResponse->alreadyVerified) {
            return $this->redirectToRoute('public_signing_view', ['token' => $token]);
        }

        return $this->render('@security/public/signing/otp.html.twig', [
            'token' => $token,
            'notificationChannel' => $otpResponse->notificationChannel->value,
            'maskedDestination' => $otpResponse->maskedDestination,
            'attemptsLeft' => null,
            'error' => null,
        ]);
    }

    #[Route('/signing/{token}/otp', name: 'public_signing_otp_post', methods: ['POST'])]
    public function handle(
        string $token,
        SendEnvelopeOtpService $sendOtp,
        VerifyEnvelopeOtpService $verifyOtp,
        Request $request,
    ): Response {
        $limiter = $this->signatureTokenLimiter->create($request->getClientIp() ?? 'unknown');

        if (!$limiter->consume(1)->isAccepted()) {
            return new Response('Demasiados intentos. Por favor espere.', Response::HTTP_TOO_MANY_REQUESTS);
        }

        if (!$this->signatureOtpSignerLimiter->create(hash('sha256', $token))->consume(1)->isAccepted()) {
            return new Response('Demasiados intentos. Por favor espere.', Response::HTTP_TOO_MANY_REQUESTS);
        }

        if ('resend' === $request->request->getString('action')) {
            try {
                $otpResponse = $sendOtp(new SendEnvelopeOtpRequest(tokenPlainValue: $token, context: $this->context($request)));
            } catch (SigningWhileImpersonatingException) {
                return $this->render('@security/public/sign/impersonating.html.twig', [], new Response('', Response::HTTP_FORBIDDEN));
            } catch (SignatureTokenInvalidException) {
                return $this->render('@security/public/signing/invalid.html.twig', [], new Response('', Response::HTTP_NOT_FOUND));
            }

            return $this->render('@security/public/signing/otp.html.twig', [
                'token' => $token,
                'notificationChannel' => $otpResponse->notificationChannel->value,
                'maskedDestination' => $otpResponse->maskedDestination,
                'attemptsLeft' => null,
                'error' => null,
                'resent' => true,
            ]);
        }

        try {
            $verifyResponse = $verifyOtp(new VerifyEnvelopeOtpRequest(
                tokenPlainValue: $token,
                otpCode: $request->request->getString('otp_code'),
                context: $this->context($request),
            ));
        } catch (SigningWhileImpersonatingException) {
            return $this->render('@security/public/sign/impersonating.html.twig', [], new Response('', Response::HTTP_FORBIDDEN));
        } catch (SignatureTokenInvalidException) {
            return $this->render('@security/public/signing/invalid.html.twig', [], new Response('', Response::HTTP_NOT_FOUND));
        }

        if ($verifyResponse->verified) {
            $request->getSession()->set('signing_otp_verified_' . hash('sha256', $token), true);

            return $this->redirectToRoute('public_signing_view', ['token' => $token]);
        }

        return $this->render('@security/public/signing/otp.html.twig', [
            'token' => $token,
            'notificationChannel' => $verifyResponse->notificationChannel->value,
            'maskedDestination' => $verifyResponse->maskedDestination,
            'attemptsLeft' => $verifyResponse->attemptsLeft,
            'error' => $verifyResponse->locked ? 'locked' : 'invalid',
        ]);
    }

    private function context(Request $request): SigningContext
    {
        return new SigningContext(
            ip: $request->getClientIp() ?? '',
            userAgent: $request->headers->get('User-Agent') ?? '',
            acceptLanguage: $request->headers->get('Accept-Language') ?? '',
        );
    }
}
