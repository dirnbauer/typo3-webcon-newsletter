<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight\Check;

use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\FixTarget;

/** Mail programs cut long subjects, on phones after some 60 characters or fewer. */
readonly class SubjectLengthCheck extends AbstractCheck
{
    private const int LENGTH = 60;

    public function getIdentifier(): string
    {
        return 'subject-length';
    }

    public function getPosition(): int
    {
        return 20;
    }

    public function check(PreflightContext $context): PreflightResult
    {
        $length = mb_strlen($context->issue->subject);

        return $length > self::LENGTH
            ? $this->warned('subjectLength.warning', FixTarget::StepIssue, ['length' => $length, 'limit' => self::LENGTH])
            : $this->passed('subjectLength.passed');
    }
}
