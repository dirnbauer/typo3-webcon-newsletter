<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend\Wizard;

use TYPO3\CMS\Core\Utility\GeneralUtility;
use Webconsulting\WebconNewsletter\Backend\Labels;
use Webconsulting\WebconNewsletter\Contract\AccountDirectoryInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\DirectoryRead;
use Webconsulting\WebconNewsletter\Domain\Dto\RecipientList;
use Webconsulting\WebconNewsletter\Domain\Dto\Segment;
use Webconsulting\WebconNewsletter\Domain\Dto\Sender;
use Webconsulting\WebconNewsletter\Domain\Enum\LogAction;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Repository\IssueRepository;
use Webconsulting\WebconNewsletter\Domain\Repository\LogRepository;
use Webconsulting\WebconNewsletter\Support\Cast;

/** Step 4: lists, segments, excluded lists, sender, reply-to and the consent statement. */
readonly class RecipientsStep implements StepInterface
{
    private const string L = 'webcon_newsletter.wizard:step4.';

    public function __construct(
        private IssueRepository $issues,
        private LogRepository $log,
        private AccountDirectoryInterface $directory,
        private Labels $labels,
    ) {}

    public function number(): int
    {
        return 4;
    }

    public function isComplete(WizardContext $context): bool
    {
        $issue = $context->issue;

        return $issue !== null && ($issue->listIds !== [] || $issue->segmentIds !== []) && $issue->senderId > 0
            && $issue->replyTo !== '' && $issue->consentConfirmedAt !== null;
    }

    public function view(WizardContext $context, array $input): array
    {
        $issue = $context->issue();
        $reload = Cast::bool($input['reload'] ?? false);
        $lists = $this->directory->lists($context->site, $reload);
        $segments = $this->directory->segments($context->site, $reload);
        $senders = $this->directory->senders($context->site, $reload);
        $untouched = $this->isUntouched($issue);
        $chosen = [
            'lists' => array_key_exists('sent', $input) ? Cast::uids($input['lists'] ?? []) : ($untouched ? $context->masterData->defaultListIds : $issue->listIds),
            'segments' => array_key_exists('sent', $input) ? Cast::uids($input['segments'] ?? []) : $issue->segmentIds,
            'exclude' => array_key_exists('sent', $input) ? Cast::uids($input['exclude'] ?? []) : ($untouched ? $context->masterData->exclusionListIds : $issue->exclusionListIds),
        ];
        $counted = Cast::uids($input['counted'] ?? []);
        $total = 0;
        $listRows = [];
        foreach ($lists->value ?? [] as $list) {
            /** @var RecipientList $list */
            $checked = in_array($list->id, $chosen['lists'], true);
            $total += $checked ? $list->contacts : 0;
            $listRows[] = [
                'id' => $list->id,
                'name' => $list->name,
                'contacts' => $this->labels->get(self::L . 'contacts', ['count' => $list->contacts]),
                'checked' => $checked,
                'excluded' => in_array($list->id, $chosen['exclude'], true),
            ];
        }
        $segmentRows = [];
        $uncounted = 0;
        foreach ($segments->value ?? [] as $segment) {
            /** @var Segment $segment */
            $checked = in_array($segment->id, $chosen['segments'], true);
            $count = '';
            if (in_array($segment->id, $counted, true)) {
                $read = $this->directory->segmentCount($context->site, $segment->id);
                $contacts = $read->value?->contacts;
                $count = $contacts !== null
                    ? $this->labels->get(self::L . 'contacts', ['count' => $contacts])
                    : $this->labels->get(self::L . ($read->error !== null ? 'count.failed' : 'count.pending'));
                $total += $checked && $contacts !== null ? $contacts : 0;
                $uncounted += $checked && $contacts === null ? 1 : 0;
            } else {
                $uncounted += $checked ? 1 : 0;
            }
            $segmentRows[] = ['id' => $segment->id, 'name' => $segment->name, 'category' => $segment->category, 'checked' => $checked, 'count' => $count];
        }
        $senderId = array_key_exists('sent', $input) ? Cast::int($input['sender'] ?? 0) : ($issue->senderId ?: $context->masterData->senderId);
        $senderRows = array_map(fn(Sender $sender): array => [
            'id' => $sender->id,
            'label' => sprintf('%s <%s>', $sender->name, $sender->email) . ($sender->active ? '' : ' – ' . $this->labels->get(self::L . 'sender.inactive')),
            'active' => $sender->active,
            'selected' => $sender->id === $senderId,
        ], $senders->value ?? []);
        if (count($senderRows) === 1 && $senderId === 0) {
            $senderRows[0]['selected'] = true;
        }

        return [
            'lists' => $listRows,
            'segments' => $segmentRows,
            'senders' => $senderRows,
            'replyTo' => array_key_exists('sent', $input) ? Cast::string($input['reply_to'] ?? '') : ($issue->replyTo ?: $context->masterData->replyTo),
            'consent' => array_key_exists('sent', $input) ? Cast::bool($input['consent'] ?? false) : $issue->consentConfirmedAt !== null,
            'consentAt' => $this->labels->date($issue->consentConfirmedAt, true),
            'counted' => implode(',', $counted),
            'total' => $this->labels->get(self::L . 'total', ['count' => $total]),
            'hasTotal' => $chosen['lists'] !== [] || $chosen['segments'] !== [],
            'uncounted' => $uncounted,
            'uncountedText' => $this->labels->get(self::L . 'total.uncounted', ['count' => $uncounted]),
            'readAt' => $this->labels->date($lists->readAt, true),
            'problems' => array_values(array_filter([$this->problem($lists), $this->problem($segments), $this->problem($senders)])),
            'noLists' => $lists->error === null && ($lists->value ?? []) === [],
            'dryRun' => !$context->transport->isLive(),
        ];
    }

    public function handle(WizardContext $context, string $action, string $argument, array $input): StepResult
    {
        $issue = $context->issue();
        $result = new StepResult($issue);
        $known = static fn(DirectoryRead $read): array => array_map(static fn(RecipientList|Segment|Sender $entry): int => $entry->id, $read->value ?? []);
        $knownLists = $known($this->directory->lists($context->site));
        // Ids Brevo did not name are dropped; without an answer from Brevo the editor's choice stands.
        $pick = static fn(mixed $ids, array $allowed): array => $allowed === [] ? Cast::uids($ids) : array_values(array_intersect(Cast::uids($ids), $allowed));
        $lists = $pick($input['lists'] ?? [], $knownLists);
        $segments = $pick($input['segments'] ?? [], $known($this->directory->segments($context->site)));
        $exclude = $pick($input['exclude'] ?? [], $knownLists);
        $fields = ['list_ids' => $lists, 'segment_ids' => $segments, 'exclusion_list_ids' => $exclude];

        if ($lists === [] && $segments === []) {
            $result->error('lists', $this->labels->get(self::L . 'error.noRecipients'));
        }
        if (array_intersect($lists, $exclude) !== []) {
            $result->error('exclude', $this->labels->get(self::L . 'error.excludedChosen'));
        }

        $senderId = Cast::int($input['sender'] ?? 0);
        $sender = null;
        foreach ($this->directory->senders($context->site)->value ?? [] as $candidate) {
            /** @var Sender $candidate */
            $sender = $candidate->id === $senderId ? $candidate : $sender;
        }
        if ($senderId === 0) {
            $result->error('sender', $this->labels->get(self::L . 'error.sender'));
        } elseif ($sender !== null && !$sender->active) {
            $result->error('sender', $this->labels->get(self::L . 'error.senderInactive'));
        }
        $fields['sender_id'] = $senderId;

        $replyTo = trim(Cast::string($input['reply_to'] ?? ''));
        if ($replyTo === '' || !GeneralUtility::validEmail($replyTo)) {
            $result->error('reply_to', $this->labels->get(self::L . ($replyTo === '' ? 'error.replyToEmpty' : 'error.replyTo')));
        } else {
            $fields['reply_to'] = $replyTo;
        }

        // The statement is about this selection: another selection needs a new one.
        $sameSelection = $lists == $issue->listIds && $segments == $issue->segmentIds && $exclude == $issue->exclusionListIds;
        $consent = Cast::bool($input['consent'] ?? false);
        $confirmNow = $consent && ($issue->consentConfirmedAt === null || !$sameSelection);
        if ($action === 'save' && !$consent) {
            $result->error('consent', $this->labels->get(self::L . 'error.consent'));
        }
        if (!$consent) {
            $fields += ['consent_confirmed_by' => 0, 'consent_confirmed_at' => 0];
        } elseif ($confirmNow && $result->errors === []) {
            $fields += ['consent_confirmed_by' => $context->user, 'consent_confirmed_at' => time()];
        } elseif ($confirmNow) {
            $fields += ['consent_confirmed_by' => 0, 'consent_confirmed_at' => 0];
        }

        $result->issue = $this->issues->update($issue, $fields, $context->user);
        if (isset($fields['consent_confirmed_at']) && $fields['consent_confirmed_at'] > 0) {
            $this->log->add($issue->uid, $issue->pid, LogAction::ConsentConfirmed, $context->user, ['lists' => $lists, 'segments' => $segments, 'excluded' => $exclude]);
        }

        if ($action === 'count') {
            $counted = array_values(array_unique([...Cast::uids($input['counted'] ?? ''), (int)$argument]));
            $this->directory->segmentCount($context->site, (int)$argument, true);
            $result->errors = [];
            $result->stay = true;
            $result->once = ['counted' => implode(',', $counted)];
            $result->focus = 'segment-' . (int)$argument;
        } elseif ($action === 'reload') {
            $result->errors = [];
            $result->stay = true;
            $result->once = ['reload' => 1, 'counted' => Cast::string($input['counted'] ?? '')];
            $result->focus = 'lists';
        }

        return $result;
    }

    /** Nothing was chosen yet: the master data's defaults are proposed. */
    private function isUntouched(Issue $issue): bool
    {
        return $issue->listIds === [] && $issue->segmentIds === [] && $issue->exclusionListIds === [] && $issue->senderId === 0;
    }

    /**
     * @param DirectoryRead<mixed> $read
     *
     * @return array{message: string, retry: string, age: string}|null
     */
    private function problem(DirectoryRead $read): ?array
    {
        if ($read->error === null) {
            return null;
        }

        return [
            'message' => $this->labels->get($read->error->label(), $read->error->arguments()) ?: $read->error->getMessage(),
            'retry' => $read->retryAfter > 0 ? $this->labels->get(self::L . 'retry', ['seconds' => $read->retryAfter]) : '',
            'age' => $read->readAt === null
                ? $this->labels->get(self::L . 'cache.none')
                : $this->labels->get(self::L . 'cache.age', ['time' => $this->labels->date($read->readAt, true)]),
        ];
    }
}
