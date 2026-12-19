<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight\Check;

use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\FixTarget;

/** The contract with Brevo as processor (Art. 28 GDPR). */
readonly class ProcessingAgreementCheck extends AbstractCheck
{
    public function getIdentifier(): string
    {
        return 'processing-agreement';
    }

    public function getPosition(): int
    {
        return 230;
    }

    public function check(PreflightContext $context): PreflightResult
    {
        if (!$context->transport->isLive()) {
            return $this->passed('dryRun');
        }
        $date = $context->masterData->legal->processingAgreementDate;

        return $date === null || $date > new \DateTimeImmutable()
            ? $this->blocked('processingAgreement.blocking', FixTarget::MasterDataLegal)
            : $this->passed('processingAgreement.passed');
    }
}
