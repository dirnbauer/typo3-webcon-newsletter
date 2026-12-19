<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight\Check;

use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\FixTarget;

/** Few read to the end of a long mail, and the site sets an upper limit. */
readonly class ItemCountCheck extends AbstractCheck
{
    private const int MANY = 12;

    public function getIdentifier(): string
    {
        return 'item-count';
    }

    public function getPosition(): int
    {
        return 50;
    }

    public function check(PreflightContext $context): PreflightResult
    {
        $count = count($context->items);

        return match (true) {
            $count > $context->masterData->maxItems => $this->blocked('itemCount.blocking', FixTarget::StepContent, ['count' => $count, 'limit' => $context->masterData->maxItems]),
            $count > self::MANY => $this->warned('itemCount.warning', FixTarget::StepContent, ['count' => $count, 'limit' => self::MANY]),
            default => $this->passed('itemCount.passed', ['count' => $count]),
        };
    }
}
