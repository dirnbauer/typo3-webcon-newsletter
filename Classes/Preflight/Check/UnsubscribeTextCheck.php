<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight\Check;

use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\FixTarget;

/** The text version names the address that ends the newsletter. */
readonly class UnsubscribeTextCheck extends AbstractCheck
{
    public function getIdentifier(): string
    {
        return 'unsubscribe-text';
    }

    public function getPosition(): int
    {
        return 120;
    }

    public function check(PreflightContext $context): PreflightResult
    {
        return preg_match('/\{\{\s*unsubscribe\s*\}\}/', $context->email->text) === 1
            ? $this->passed('unsubscribeText.passed')
            : $this->blocked('unsubscribeText.blocking', FixTarget::StepDesign);
    }
}
