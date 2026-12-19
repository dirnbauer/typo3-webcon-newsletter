<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight\Check;

use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\FixTarget;

/** Brevo adds the headers for one-click unsubscribe itself. Somebody has seen them in a received mail. */
readonly class ListUnsubscribeCheck extends AbstractCheck
{
    public function getIdentifier(): string
    {
        return 'list-unsubscribe';
    }

    public function getPosition(): int
    {
        return 240;
    }

    public function check(PreflightContext $context): PreflightResult
    {
        if (!$context->transport->isLive()) {
            return $this->passed('dryRun');
        }
        $date = $context->masterData->legal->listUnsubscribeSeenDate;

        return $date === null || $date > new \DateTimeImmutable()
            ? $this->blocked('listUnsubscribe.blocking', FixTarget::MasterDataLegal)
            : $this->passed('listUnsubscribe.passed');
    }
}
