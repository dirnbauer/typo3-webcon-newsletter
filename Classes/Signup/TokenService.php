<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup;

use TYPO3\CMS\Core\Crypto\HashAlgo;
use TYPO3\CMS\Core\Crypto\HashService;
use Webconsulting\WebconNewsletter\Domain\Model\ConsentRecord;

/**
 * The token in the URL that Brevo sends a person to after the click: the uid of the consent record
 * and the moment of the request, signed. It holds no address, and it proves that this site made the
 * URL for this request. It does not prove who opens it.
 */
readonly class TokenService
{
    private const string PURPOSE = 'webcon_newsletter/confirm';

    public function __construct(
        private HashService $hashService,
    ) {}

    public function create(ConsentRecord $record): string
    {
        $payload = $record->uid . '-' . ($record->requestedAt?->getTimestamp() ?? 0);

        return $payload . '-' . $this->sign($payload, $record->siteIdentifier);
    }

    /** The uid of the record the token was made for, or null when it was not made by this site. */
    public function recordUid(string $token, string $siteIdentifier): ?int
    {
        if (preg_match('/^((\d{1,10})-\d{1,12})-([0-9a-f]{64})$/D', $token, $parts) !== 1) {
            return null;
        }

        return hash_equals($this->sign($parts[1], $siteIdentifier), $parts[3]) ? (int)$parts[2] : null;
    }

    /** What the consent record keeps of the token. */
    public function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** A key for caches and limits that does not give the address or the client away. */
    public function pseudonym(string $siteIdentifier, #[\SensitiveParameter] string $value): string
    {
        return $this->hashService->hmac($siteIdentifier . '|' . $value, 'webcon_newsletter/pseudonym', HashAlgo::SHA256);
    }

    private function sign(string $payload, string $siteIdentifier): string
    {
        return $this->hashService->hmac($payload . '|' . $siteIdentifier, self::PURPOSE, HashAlgo::SHA256);
    }
}
