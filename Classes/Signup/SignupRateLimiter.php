<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup;

use TYPO3\CMS\Core\RateLimiter\RateLimiterFactoryInterface;

/**
 * Keeps the form from being used to fill somebody's inbox, or to try many addresses. The storage
 * holds pseudonyms, no addresses.
 */
readonly class SignupRateLimiter
{
    /** One mail per address in this many seconds. Checked against the consent records. */
    public const int SECONDS_BETWEEN_MAILS = 600;

    /** An office behind one address must be able to sign up. */
    private const int PER_CLIENT_AND_HOUR = 20;
    private const int PER_ADDRESS_AND_DAY = 5;

    public function __construct(
        private RateLimiterFactoryInterface $rateLimiterFactory,
        private TokenService $tokenService,
    ) {}

    public function acceptsClient(string $siteIdentifier, string $clientAddress): bool
    {
        return $clientAddress === '' || $this->accepts('client', self::PER_CLIENT_AND_HOUR, '1 hour', $this->tokenService->pseudonym($siteIdentifier, $clientAddress));
    }

    public function acceptsAddress(string $siteIdentifier, #[\SensitiveParameter] string $email): bool
    {
        return $this->accepts('address', self::PER_ADDRESS_AND_DAY, '1 day', $this->tokenService->pseudonym($siteIdentifier, $email));
    }

    private function accepts(string $name, int $limit, string $interval, string $key): bool
    {
        return $this->rateLimiterFactory->createLimiter([
            'id' => 'webcon-newsletter-signup-' . $name,
            'policy' => 'sliding_window',
            'limit' => $limit,
            'interval' => $interval,
        ], $key)->consume()->isAccepted();
    }
}
