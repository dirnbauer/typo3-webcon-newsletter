<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight\Check;

use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\FixTarget;

/** Somebody has looked at the mail in a mail program since the last change. */
readonly class TestMailCheck extends AbstractCheck
{
    public function getIdentifier(): string
    {
        return 'test-mail';
    }

    public function getPosition(): int
    {
        return 300;
    }

    public function check(PreflightContext $context): PreflightResult
    {
        return $context->issue->isTested() ? $this->passed('testMail.passed') : $this->warned('testMail.warning', FixTarget::StepChecks);
    }
}
