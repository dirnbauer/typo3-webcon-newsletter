<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup;

use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use Webconsulting\WebconNewsletter\Domain\Enum\ErrorClass;
use Webconsulting\WebconNewsletter\Domain\ErrorCode;
use Webconsulting\WebconNewsletter\Domain\Exception\TransportException;

/**
 * Writes failures to TYPO3's log, never with an address, and remembers a broken configuration: while
 * it lasts, every visitor gets the same answer, also one whose address needs no call to Brevo.
 */
readonly class SignupLog
{
    private const int LOG_PAUSE = 3600;
    private const int BROKEN_LIFETIME = 86400;

    public function __construct(
        private LoggerInterface $logger,
        #[Autowire(service: 'cache.webcon_newsletter')]
        private FrontendInterface $cache,
    ) {}

    public function failure(string $siteIdentifier, ErrorCode $code, int $consentUid = 0, ?TransportException $error = null, bool $gaveUp = false): void
    {
        $level = $code->logLevel($gaveUp);
        if ($level === null) {
            return;
        }
        if ($code->errorClass() === ErrorClass::Configuration) {
            $this->cache->set(self::brokenKey($siteIdentifier), $code->value, [], self::BROKEN_LIFETIME);
            $key = 'signup-logged-' . sha1($siteIdentifier . $code->value);
            if ($this->cache->has($key)) {
                return;
            }
            $this->cache->set($key, true, [], self::LOG_PAUSE);
        }
        $this->logger->log($level, $gaveUp ? 'Newsletter sign-up {code}: gave up.' : 'Newsletter sign-up {code}.', [
            ...($error?->toLog() ?? []),
            'brevoCode' => $error->brevoCode ?? '',
            // toLog() has a "code" too: Brevo's.
            'code' => $code->value,
            'site' => $siteIdentifier,
            'consent' => $consentUid,
        ]);
    }

    public function information(string $siteIdentifier, string $message, int $consentUid = 0): void
    {
        $this->logger->log(LogLevel::INFO, $message, ['site' => $siteIdentifier, 'consent' => $consentUid]);
    }

    public function accepted(string $siteIdentifier): void
    {
        $this->cache->remove(self::brokenKey($siteIdentifier));
    }

    /** The configuration error that Brevo reported last, if no request went through since. */
    public function broken(string $siteIdentifier): ?ErrorCode
    {
        $value = $this->cache->get(self::brokenKey($siteIdentifier));

        return is_string($value) ? ErrorCode::tryFrom($value) : null;
    }

    private static function brokenKey(string $siteIdentifier): string
    {
        return 'signup-broken-' . sha1($siteIdentifier);
    }
}
