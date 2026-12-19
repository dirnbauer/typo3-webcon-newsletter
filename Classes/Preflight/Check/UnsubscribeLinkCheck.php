<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight\Check;

use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\FixTarget;
use Webconsulting\WebconNewsletter\Preflight\MailDocument;

/** A reader can see and click the link that ends the newsletter. Looked for in the finished mail. */
readonly class UnsubscribeLinkCheck extends AbstractCheck
{
    private const string TAG = 'unsubscribe';

    public function getIdentifier(): string
    {
        return 'unsubscribe-link';
    }

    public function getPosition(): int
    {
        return 110;
    }

    public function check(PreflightContext $context): PreflightResult
    {
        return (new MailDocument($context->email->html))->hasVisibleLink(self::TAG)
            ? $this->passed('unsubscribeLink.passed')
            : $this->blocked('unsubscribeLink.blocking', FixTarget::StepDesign);
    }
}
