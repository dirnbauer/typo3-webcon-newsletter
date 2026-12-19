<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight\Check;

use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\FixTarget;
use Webconsulting\WebconNewsletter\Domain\Enum\PreflightStage;

/** What goes to Brevo is what was approved: a page, a setting or the theme may have changed since. */
readonly class ApprovedContentCheck extends AbstractCheck
{
    public function getIdentifier(): string
    {
        return 'approved-content';
    }

    public function getPosition(): int
    {
        return 900;
    }

    public function check(PreflightContext $context): PreflightResult
    {
        if ($context->stage !== PreflightStage::Handover) {
            return $this->passed('approvedContent.later');
        }

        return $context->issue->contentHash !== '' && hash_equals($context->issue->contentHash, $context->email->hash())
            ? $this->passed('approvedContent.passed')
            : $this->blocked('approvedContent.blocking', FixTarget::StepApproval);
    }
}
