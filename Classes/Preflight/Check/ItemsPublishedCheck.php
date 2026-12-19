<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight\Check;

use Webconsulting\WebconNewsletter\Contract\CollectorInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\FixTarget;
use Webconsulting\WebconNewsletter\Preflight\DetailText;

/** Every record is still there, public and translated when the mail goes out. */
readonly class ItemsPublishedCheck extends AbstractCheck
{
    public function __construct(
        private CollectorInterface $collector,
        private DetailText $text,
    ) {}

    public function getIdentifier(): string
    {
        return 'items-published';
    }

    public function getPosition(): int
    {
        return 60;
    }

    public function check(PreflightContext $context): PreflightResult
    {
        $problems = [];
        foreach ($context->items as $item) {
            $candidate = $this->collector->recheck($context->issue, $item);
            if ($candidate === null) {
                $problems[] = $item->title . ': ' . $this->text->translate('webcon_newsletter.preflight:itemsPublished.gone');
            } elseif ($candidate->leftOutReason !== null) {
                $problems[] = $item->title . ': ' . $this->text->translate($candidate->leftOutReason->label());
            }
        }

        return $problems === []
            ? $this->passed('itemsPublished.passed')
            : $this->blocked('itemsPublished.blocking', FixTarget::StepContent, ['count' => count($problems)], $problems);
    }
}
