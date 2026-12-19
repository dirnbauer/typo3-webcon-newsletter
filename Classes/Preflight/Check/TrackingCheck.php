<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight\Check;

use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\FixTarget;
use Webconsulting\WebconNewsletter\Domain\Enum\TrackingDecision;

/** Brevo measures opens and clicks by default. Somebody decided about it, and looked. */
readonly class TrackingCheck extends AbstractCheck
{
    public function getIdentifier(): string
    {
        return 'tracking';
    }

    public function getPosition(): int
    {
        return 220;
    }

    public function check(PreflightContext $context): PreflightResult
    {
        $legal = $context->masterData->legal;

        return match ($legal->tracking) {
            TrackingDecision::Undecided => $this->blocked('tracking.undecided', FixTarget::MasterDataLegal),
            TrackingDecision::Off => $legal->trackingVerifiedDate === null || $legal->trackingVerifiedDate > new \DateTimeImmutable()
                ? $this->blocked('tracking.notVerified', FixTarget::MasterDataLegal)
                : $this->passed('tracking.off'),
            TrackingDecision::Consent => $this->passed('tracking.consent'),
        };
    }
}
