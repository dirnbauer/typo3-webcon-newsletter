<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight\Check;

use Webconsulting\WebconNewsletter\Domain\Dto\Candidate;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\FixTarget;
use Webconsulting\WebconNewsletter\Domain\Model\IssueItem;
use Webconsulting\WebconNewsletter\Source\EarlierIssueLookup;

/** Readers may have seen a record already. */
readonly class EarlierIssueCheck extends AbstractCheck
{
    public function __construct(
        private EarlierIssueLookup $earlierIssues,
    ) {}

    public function getIdentifier(): string
    {
        return 'earlier-issue';
    }

    public function getPosition(): int
    {
        return 70;
    }

    public function check(PreflightContext $context): PreflightResult
    {
        $uses = $this->earlierIssues->find($context->issue, array_map(
            static fn(IssueItem $item): Candidate => new Candidate($item->source, $item->recordTable, $item->recordUid, $item->title),
            $context->items,
        ));
        $details = [];
        foreach ($context->items as $item) {
            $use = $uses[$item->key()] ?? null;
            if ($use !== null) {
                $details[] = $item->title . ': ' . $use->issueTitle . ' (' . $use->issueDate->format('Y-m-d') . ')';
            }
        }

        return $details === [] ? $this->passed('earlierIssue.passed') : $this->warned('earlierIssue.warning', FixTarget::StepContent, ['count' => count($details)], $details);
    }
}
