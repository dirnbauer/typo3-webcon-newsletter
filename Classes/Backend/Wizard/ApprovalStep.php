<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend\Wizard;

use Webconsulting\WebconNewsletter\Backend\Access;
use Webconsulting\WebconNewsletter\Backend\Labels;
use Webconsulting\WebconNewsletter\Contract\AccountDirectoryInterface;
use Webconsulting\WebconNewsletter\Contract\HandoverServiceInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\RecipientList;
use Webconsulting\WebconNewsletter\Domain\Dto\Segment;
use Webconsulting\WebconNewsletter\Domain\Dto\Sender;
use Webconsulting\WebconNewsletter\Domain\Enum\IssueState;
use Webconsulting\WebconNewsletter\Domain\Exception\NewsletterException;
use Webconsulting\WebconNewsletter\Domain\Exception\TransportException;
use Webconsulting\WebconNewsletter\Domain\IssueStateMachine;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Repository\IssueRepository;
use Webconsulting\WebconNewsletter\Domain\Repository\ItemRepository;
use Webconsulting\WebconNewsletter\Support\Cast;

/** Step 7: the summary, the approval and the hand-over to Brevo. */
readonly class ApprovalStep implements StepInterface
{
    private const string L = 'webcon_newsletter.wizard:step7.';

    public function __construct(
        private IssueRepository $issues,
        private ItemRepository $items,
        private IssueStateMachine $stateMachine,
        private HandoverServiceInterface $handover,
        private AccountDirectoryInterface $directory,
        private ChecksStep $checks,
        private Access $access,
        private Labels $labels,
    ) {}

    public function number(): int
    {
        return 7;
    }

    public function isComplete(WizardContext $context): bool
    {
        return false;
    }

    public function view(WizardContext $context, array $input): array
    {
        $issue = $context->issue();
        $isDraft = $issue->state === IssueState::Draft;
        $report = $isDraft ? $this->checks->report($context, $issue) : ['blocked' => false, 'blocking' => [], 'checksFailed' => ''];
        $problem = $isDraft ? $this->handover->approvalProblem($issue, $context->user) : null;
        $mayApprove = $this->access->may('approve');
        $earliest = new \DateTimeImmutable('+' . HandoverServiceInterface::MINUTES_AHEAD . ' minutes');
        $error = TransportException::fromLog(Cast::map(json_decode($issue->lastError, true)));

        return [
            'summary' => $this->summary($context, $issue),
            'state' => $issue->state->value,
            'stateLabel' => $this->labels->get($issue->state->label()),
            'isDraft' => $isDraft,
            'isApproved' => $issue->state === IssueState::Approved,
            'isHandedOver' => $issue->state === IssueState::HandedOver,
            'isFailed' => $issue->state === IssueState::Failed,
            'blocked' => $report['blocked'],
            'blocking' => $report['blocking'],
            'checksFailed' => $report['checksFailed'],
            'mayApprove' => $mayApprove,
            'canApprove' => $mayApprove && $problem === null,
            'approveGroups' => implode(', ', $this->access->groupsWith('approve')),
            'approvalProblem' => $problem === null ? '' : $this->labels->get($problem),
            'mayHandOver' => $this->access->may('handover'),
            'handoverGroups' => implode(', ', $this->access->groupsWith('handover')),
            'approvedText' => $issue->approvedAt === null ? '' : $this->labels->get(self::L . 'approved.by', [
                'name' => $this->access->userName($issue->approvedBy),
                'time' => $this->labels->date($issue->approvedAt, true),
            ]),
            'sendAt' => Cast::string($input['send_at'] ?? ($issue->sendAt?->format('Y-m-d\TH:i') ?? '')),
            'sendAtText' => $this->labels->date($issue->sendAt, true),
            'canSchedule' => $issue->sendAt !== null && $issue->sendAt >= $earliest,
            'earliest' => $earliest->format('Y-m-d\TH:i'),
            'minutesAhead' => HandoverServiceInterface::MINUTES_AHEAD,
            'timeZone' => date_default_timezone_get(),
            'live' => $context->transport->isLive(),
            'lastError' => $error === null ? '' : ($this->labels->get($error->label(), $error->arguments()) ?: $error->getMessage()),
            'campaignUrl' => $this->handover->campaignUrl($issue),
        ];
    }

    public function handle(WizardContext $context, string $action, string $argument, array $input): StepResult
    {
        $issue = $context->issue();
        $result = new StepResult($issue);
        $result->stay = true;
        $result->focus = 'handover';

        // The send date belongs to every button of this step: nobody has to save it first.
        $sendAt = trim(Cast::string($input['send_at'] ?? ''));
        $moment = $sendAt === '' ? null : (\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', substr($sendAt, 0, 16)) ?: null);
        $earliest = new \DateTimeImmutable('+' . HandoverServiceInterface::MINUTES_AHEAD . ' minutes');
        if ($sendAt !== '' && $moment === null) {
            $result->error('send_at', $this->labels->get('webcon_newsletter.wizard:step1.error.sendAt'));
        } elseif ($moment !== null && $moment < $earliest && $moment->getTimestamp() !== $issue->sendAt?->getTimestamp()) {
            $result->error('send_at', $this->labels->get('webcon_newsletter.wizard:step1.error.sendAtSoon', ['minutes' => HandoverServiceInterface::MINUTES_AHEAD]));
        } elseif ($issue->state->isEditable() && $moment?->getTimestamp() !== $issue->sendAt?->getTimestamp()) {
            $issue = $result->issue = $this->issues->update($issue, ['send_at' => $moment ?? 0], $context->user);
        }
        if ($result->errors !== [] || in_array($action, ['save', 'sendDate'], true)) {
            $result->focus = $result->errors !== [] ? 'send_at' : 'handover';
            if ($action === 'sendDate' && $result->errors === []) {
                $result->notice(StepResult::OK, $this->labels->get(self::L . 'sendDate.saved'));
            }

            return $result;
        }

        try {
            if ($action === 'approve') {
                if (!$this->access->may('approve')) {
                    $result->error('approve', $this->labels->get(self::L . 'approve.denied'));

                    return $result;
                }
                $result->issue = $this->handover->approve($issue, $context->user);
                $result->notice(StepResult::OK, $this->labels->get(self::L . 'approve.done'));
            } elseif ($action === 'reopen') {
                $result->issue = $this->stateMachine->contentChanged($issue, $context->user);
                $result->notice(StepResult::INFO, $this->labels->get(self::L . 'reopen.done'));
            } elseif ($action === 'handOver' || $action === 'schedule') {
                if (!$this->access->may('handover')) {
                    $result->error('handover', $this->labels->get(self::L . 'handover.denied'));

                    return $result;
                }
                if ($action === 'schedule' && ($issue->sendAt === null || $issue->sendAt < $earliest)) {
                    $result->error('send_at', $this->labels->get(self::L . ($issue->sendAt === null ? 'error.noSendDate' : 'error.sendDatePast'), ['minutes' => HandoverServiceInterface::MINUTES_AHEAD]));
                    $result->focus = 'send_at';

                    return $result;
                }
                if ($issue->state === IssueState::Approved) {
                    $issue = $result->issue = $this->handover->handOver($issue, $context->user);
                }
                if ($action === 'schedule') {
                    $issue = $result->issue = $this->handover->schedule($issue, $context->user);
                }
                $result->toDetail = true;
                $result->notice(StepResult::OK, $this->labels->get(self::L . ($action === 'schedule' ? 'schedule.done' : 'handover.done'), [
                    'time' => $this->labels->date($issue->sendAt, true),
                    'dryRun' => $context->transport->isLive() ? 'no' : 'yes',
                ]));
            }
        } catch (NewsletterException $exception) {
            // The service has logged it and stored it in the issue: show the issue as it is now.
            $current = $result->issue = $this->issues->find($issue->uid) ?? $issue;
            $result->error($action === 'approve' ? 'approve' : 'handover', $this->labels->get($exception->label(), $exception->arguments()) ?: $exception->getMessage());
            $result->toDetail = !$current->state->isEditable();
        }

        return $result;
    }

    /**
     * @return list<array{label: string, value: string, step: int}>
     */
    private function summary(WizardContext $context, Issue $issue): array
    {
        $names = static function (array $ids, array $entries): string {
            $found = [];
            foreach ($entries as $entry) {
                /** @var RecipientList|Segment $entry */
                if (in_array($entry->id, $ids, true)) {
                    $found[] = $entry->name;
                }
            }

            return implode(', ', $found !== [] ? $found : array_map(static fn(int $id): string => '#' . $id, $ids));
        };
        $lists = $this->directory->lists($context->site)->value ?? [];
        $recipients = array_filter([
            $issue->listIds === [] ? '' : $names($issue->listIds, $lists),
            $issue->segmentIds === [] ? '' : $names($issue->segmentIds, $this->directory->segments($context->site)->value ?? []),
        ]);
        $sender = '';
        foreach ($this->directory->senders($context->site)->value ?? [] as $candidate) {
            /** @var Sender $candidate */
            if ($candidate->id === $issue->senderId) {
                $sender = sprintf('%s <%s>', $candidate->name, $candidate->email);
            }
        }
        $count = count($this->items->findByIssue($issue->uid, false));
        $row = fn(string $key, string $value, int $step): array => [
            'label' => $this->labels->get(self::L . 'summary.' . $key),
            'value' => $value !== '' ? $value : $this->labels->get(self::L . 'summary.missing'),
            'missing' => $value === '',
            'step' => $step,
        ];

        // Without a choice of its own the issue takes the theme of the master data, as in step 5.
        $preset = $issue->preset !== '' ? $issue->preset : $context->masterData->design->preset;

        return [
            $row('name', $issue->title, 1),
            $row('subject', $issue->subject, 1),
            $row('preheader', $issue->preheader !== '' ? $issue->preheader : $this->labels->get(self::L . 'summary.preheaderAuto'), 1),
            $row('items', $count === 0 ? '' : $this->labels->get(self::L . 'summary.itemCount', ['count' => $count]), 3),
            $row('recipients', implode(' + ', $recipients), 4),
            $row('excluded', $issue->exclusionListIds === [] ? $this->labels->get(self::L . 'summary.none') : $names($issue->exclusionListIds, $lists), 4),
            $row('sender', $sender, 4),
            $row('replyTo', $issue->replyTo, 4),
            $row('preset', $this->labels->get('webcon_newsletter.wizard:step5.preset.' . $preset) ?: $preset, 5),
            $row('size', $issue->htmlBytes > 0 ? $this->labels->get(self::L . 'summary.sizeValue', ['size' => round($issue->htmlBytes / 1000, 1)]) : $this->labels->get(self::L . 'summary.sizeLater'), 5),
            $row('transport', $this->labels->get($context->transport->reason->label()), 0),
        ];
    }
}
