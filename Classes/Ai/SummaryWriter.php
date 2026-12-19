<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Ai;

use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Webconsulting\WebconNewsletter\Contract\SummaryWriterInterface;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Model\IssueItem;

/** Placeholder of package 0, replaced by the package that owns this file. */
#[AsAlias(SummaryWriterInterface::class)]
readonly class SummaryWriter implements SummaryWriterInterface
{
    public function isAvailable(): bool
    {
        return false;
    }

    public function suggest(Issue $issue, IssueItem $item, int $user): IssueItem
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }

    public function accept(Issue $issue, IssueItem $item, int $user, ?string $editedText = null): IssueItem
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }

    public function discard(Issue $issue, IssueItem $item, int $user): IssueItem
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }
}
