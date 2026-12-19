<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight\Check;

use Webconsulting\WebconNewsletter\Contract\AccountDirectoryInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Dto\RecipientList;
use Webconsulting\WebconNewsletter\Domain\Enum\FixTarget;

/** Somebody gets the mail, and an editor confirmed that all of them agreed to it. */
readonly class RecipientsCheck extends AbstractCheck
{
    public function __construct(
        private AccountDirectoryInterface $directory,
    ) {}

    public function getIdentifier(): string
    {
        return 'recipients';
    }

    public function getPosition(): int
    {
        return 80;
    }

    public function check(PreflightContext $context): PreflightResult
    {
        $issue = $context->issue;
        if ($issue->listIds === [] && $issue->segmentIds === []) {
            return $this->blocked('recipients.none', FixTarget::StepRecipients);
        }
        if ($issue->consentConfirmedAt === null) {
            return $this->blocked('recipients.consent', FixTarget::StepRecipients);
        }
        $contacts = 0;
        if ($issue->listIds !== []) {
            $read = $this->directory->lists($context->site);
            if ($read->value === null) {
                return $this->blocked('recipients.unread', FixTarget::MasterDataBrevo);
            }
            $lists = array_filter($read->value, static fn(RecipientList $list): bool => in_array($list->id, $issue->listIds, true));
            if (count($lists) < count($issue->listIds)) {
                return $this->blocked('recipients.gone', FixTarget::StepRecipients);
            }
            $contacts = array_sum(array_map(static fn(RecipientList $list): int => $list->contacts, $lists));
        }
        foreach ($issue->segmentIds as $segmentId) {
            if ($contacts > 0) {
                break;
            }
            $count = $this->directory->segmentCount($context->site, $segmentId)->value;
            if ($count === null) {
                return $this->blocked('recipients.unread', FixTarget::MasterDataBrevo);
            }
            if ($count->contacts === null) {
                return $this->warned('recipients.counting', FixTarget::StepRecipients);
            }
            $contacts += $count->contacts;
        }

        return $contacts > 0 ? $this->passed('recipients.passed') : $this->blocked('recipients.empty', FixTarget::StepRecipients);
    }
}
