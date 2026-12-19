<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Configuration;

use Webconsulting\WebconNewsletter\Domain\Enum\TrackingDecision;
use Webconsulting\WebconNewsletter\Legal\LawProfile;

final readonly class LegalData
{
    /**
     * @param list<LawProfile> $profiles
     */
    public function __construct(
        public array $profiles = [LawProfile::Germany, LawProfile::Austria, LawProfile::Switzerland],
        public int $imprintPid = 0,
        public int $privacyPid = 0,
        public int $disclosurePid = 0,
        public ?\DateTimeImmutable $processingAgreementDate = null,
        public TrackingDecision $tracking = TrackingDecision::Undecided,
        public ?\DateTimeImmutable $trackingVerifiedDate = null,
        public ?\DateTimeImmutable $listUnsubscribeSeenDate = null,
    ) {}

    public function follows(LawProfile $profile): bool
    {
        return in_array($profile, $this->profiles, true);
    }
}
