<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight\Check;

use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\FixTarget;
use Webconsulting\WebconNewsletter\Domain\Model\IssueItem;

/** At least one item, each with a text, and no AI draft that nobody decided about. */
readonly class ItemsCheck extends AbstractCheck
{
    public function getIdentifier(): string
    {
        return 'items';
    }

    public function getPosition(): int
    {
        return 40;
    }

    public function check(PreflightContext $context): PreflightResult
    {
        if ($context->items === []) {
            return $this->blocked('items.none', FixTarget::StepContent);
        }
        $open = array_filter($context->items, static fn(IssueItem $item): bool => $item->hasOpenDraft());
        if ($open !== []) {
            return $this->blocked('items.openDraft', FixTarget::StepTexts, ['count' => count($open)], self::titles($open));
        }
        $empty = array_filter($context->items, static fn(IssueItem $item): bool => trim($item->text) === '' || trim($item->title) === '');

        return $empty === []
            ? $this->passed('items.passed', ['count' => count($context->items)])
            : $this->blocked('items.noText', FixTarget::StepTexts, ['count' => count($empty)], self::titles($empty));
    }

    /**
     * @param array<IssueItem> $items
     *
     * @return list<string>
     */
    private static function titles(array $items): array
    {
        return array_values(array_map(static fn(IssueItem $item): string => $item->title === '' ? $item->key() : $item->title, $items));
    }
}
