<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Contract;

use Webconsulting\WebconNewsletter\Domain\Exception\SummaryException;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Model\IssueItem;

/** AI drafts for the text of an item. Each method returns the item as it is afterwards. */
interface SummaryWriterInterface
{
    /** False hides the buttons: nr-llm is missing or has no provider. */
    public function isAvailable(): bool;

    /**
     * Asks for one summary and stores it as a draft. The text of the item does not change.
     *
     * @throws SummaryException
     */
    public function suggest(Issue $issue, IssueItem $item, int $user): IssueItem;

    /**
     * Makes the draft the text of the item, as it is or as the editor changed it. The item passed is the
     * one the editor saw: a draft that was replaced since is refused.
     *
     * @throws SummaryException
     */
    public function accept(Issue $issue, IssueItem $item, int $user, ?string $editedText = null): IssueItem;

    /**
     * @throws SummaryException
     */
    public function discard(Issue $issue, IssueItem $item, int $user): IssueItem;
}
