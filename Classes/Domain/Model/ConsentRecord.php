<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Model;

use Webconsulting\WebconNewsletter\Domain\Enum\ConsentState;
use Webconsulting\WebconNewsletter\Domain\Enum\DeliveryState;
use Webconsulting\WebconNewsletter\Domain\Enum\SignupSource;
use Webconsulting\WebconNewsletter\Domain\Enum\TrackingConsent;
use Webconsulting\WebconNewsletter\Domain\Enum\WithdrawalSource;
use Webconsulting\WebconNewsletter\Domain\ErrorCode;
use Webconsulting\WebconNewsletter\Support\Cast;

/** The proof of one sign-up. Written by Signup\ConsentRepository (package 11). */
final readonly class ConsentRecord
{
    /**
     * @param string $email empty once an unconfirmed request has expired
     * @param list<int> $listIds
     * @param array<string, string|int|float|bool> $attributes contact attributes, only while the request waits for Brevo
     * @param string $ipAddress empty unless "newsletter.signup.storeIp" is on
     */
    public function __construct(
        public int $uid,
        public int $pid,
        public string $siteIdentifier,
        #[\SensitiveParameter]
        public string $email,
        public array $listIds,
        public ?SignupSource $source,
        public string $sourceReference,
        public int $pageUid,
        public int $languageId,
        public int $frontendUser,
        public string $consentText,
        public string $consentTextHash,
        public TrackingConsent $trackingConsent,
        public string $ipAddress,
        public ?\DateTimeImmutable $requestedAt,
        public string $confirmTokenHash,
        public ?\DateTimeImmutable $confirmedAt,
        public ?\DateTimeImmutable $verifiedAt,
        public ?\DateTimeImmutable $withdrawnAt,
        public ?WithdrawalSource $withdrawalSource,
        public ConsentState $state,
        public DeliveryState $delivery,
        public int $attempts,
        public ?\DateTimeImmutable $nextAttemptAt,
        public ?ErrorCode $errorCode,
        public array $attributes = [],
    ) {}

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            uid: Cast::int($row['uid'] ?? 0),
            pid: Cast::int($row['pid'] ?? 0),
            siteIdentifier: Cast::string($row['site_identifier'] ?? ''),
            email: Cast::string($row['email'] ?? ''),
            listIds: Cast::uids(Cast::json($row['list_ids'] ?? null)),
            source: SignupSource::tryFrom(Cast::string($row['source'] ?? '')),
            sourceReference: Cast::string($row['source_reference'] ?? ''),
            pageUid: Cast::int($row['page_uid'] ?? 0),
            languageId: Cast::int($row['sys_language_uid'] ?? 0),
            frontendUser: Cast::int($row['fe_user'] ?? 0),
            consentText: Cast::string($row['consent_text'] ?? ''),
            consentTextHash: Cast::string($row['consent_text_hash'] ?? ''),
            trackingConsent: TrackingConsent::tryFrom(Cast::string($row['tracking_consent'] ?? '')) ?? TrackingConsent::NotAsked,
            ipAddress: Cast::string($row['ip_address'] ?? ''),
            requestedAt: Cast::time($row['requested_at'] ?? 0),
            confirmTokenHash: Cast::string($row['confirm_token_hash'] ?? ''),
            confirmedAt: Cast::time($row['confirmed_at'] ?? 0),
            verifiedAt: Cast::time($row['verified_at'] ?? 0),
            withdrawnAt: Cast::time($row['withdrawn_at'] ?? 0),
            withdrawalSource: WithdrawalSource::tryFrom(Cast::string($row['withdrawal_source'] ?? '')),
            state: ConsentState::tryFrom(Cast::string($row['state'] ?? '')) ?? ConsentState::Requested,
            delivery: DeliveryState::tryFrom(Cast::string($row['delivery'] ?? '')) ?? DeliveryState::None,
            attempts: Cast::int($row['attempts'] ?? 0),
            nextAttemptAt: Cast::time($row['next_attempt_at'] ?? 0),
            errorCode: ErrorCode::tryFrom(Cast::string($row['error_code'] ?? '')),
            attributes: array_filter(Cast::map(Cast::json($row['attributes'] ?? null)), is_scalar(...)),
        );
    }
}
