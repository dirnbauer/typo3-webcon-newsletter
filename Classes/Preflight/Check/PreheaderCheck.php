<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight\Check;

use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\FixTarget;

/** The line beside the subject. Without it mail programs show the first words of the mail. */
readonly class PreheaderCheck extends AbstractCheck
{
    public function getIdentifier(): string
    {
        return 'preheader';
    }

    public function getPosition(): int
    {
        return 30;
    }

    public function check(PreflightContext $context): PreflightResult
    {
        return trim($context->document->preheader) === '' ? $this->warned('preheader.warning', FixTarget::StepIssue) : $this->passed('preheader.passed');
    }
}
