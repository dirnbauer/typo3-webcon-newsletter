<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight\Check;

use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\FixTarget;

/** A mail needs a subject. */
readonly class SubjectCheck extends AbstractCheck
{
    public function getIdentifier(): string
    {
        return 'subject';
    }

    public function getPosition(): int
    {
        return 10;
    }

    public function check(PreflightContext $context): PreflightResult
    {
        return $context->issue->subject === '' ? $this->blocked('subject.missing', FixTarget::StepIssue) : $this->passed('subject.passed');
    }
}
