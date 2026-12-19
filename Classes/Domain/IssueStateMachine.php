<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use Webconsulting\WebconNewsletter\Domain\Enum\IssueState;
use Webconsulting\WebconNewsletter\Domain\Enum\LogAction;
use Webconsulting\WebconNewsletter\Domain\Exception\ConcurrentChangeException;
use Webconsulting\WebconNewsletter\Domain\Exception\InvalidTransitionException;
use Webconsulting\WebconNewsletter\Domain\Exception\NotEditableException;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Repository\LogRepository;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * The one class that changes the state of an issue. It refuses every way that is not in
 * IssueState::targets(), and writes the log row in the same transaction.
 */
readonly class IssueStateMachine
{
    private const string TABLE = 'tx_webconnewsletter_issue';

    public function __construct(
        private ConnectionPool $connectionPool,
        private LogRepository $log,
    ) {}

    public function can(Issue $issue, IssueState $target): bool
    {
        return $issue->state->canBecome($target);
    }

    /**
     * @param array<string, int|string|array<mixed>|null> $fields further columns of the same change
     * @param LogAction $action what the timeline says
     * @param array<string, mixed> $detail for the log: no addresses, no keys
     *
     * @throws InvalidTransitionException
     * @throws ConcurrentChangeException when the issue is no longer in the state it was read in
     */
    public function transition(Issue $issue, IssueState $target, int $user, array $fields = [], LogAction $action = LogAction::StateChanged, array $detail = []): Issue
    {
        if (!$issue->state->canBecome($target)) {
            throw InvalidTransitionException::between($issue->state, $target);
        }
        $connection = $this->connection();

        return $connection->transactional(function () use ($connection, $issue, $target, $user, $fields, $action, $detail): Issue {
            $affected = $connection->update(
                self::TABLE,
                [...$fields, 'state' => $target->value, 'tstamp' => time()],
                ['uid' => $issue->uid, 'state' => $issue->state->value, 'deleted' => 0],
            );
            if ($affected !== 1) {
                throw ConcurrentChangeException::forIssue($issue->uid);
            }
            $this->log->add($issue->uid, $issue->pid, $action, $user, [...$detail, 'from' => $issue->state->value, 'to' => $target->value]);

            return $this->get($issue->uid);
        });
    }

    /**
     * An editor changed something the mail shows: remembers who and when, and takes an approved,
     * handed-over or failed issue back to "draft".
     *
     * @throws NotEditableException while the issue is on its way, scheduled or sent
     */
    public function contentChanged(Issue $issue, int $user): Issue
    {
        $issue = $this->get($issue->uid);
        if (!$issue->state->isEditable()) {
            throw NotEditableException::inState($issue->uid, $issue->state);
        }
        $edited = ['edited_by' => $user, 'edited_at' => time()];
        if ($issue->state === IssueState::Draft) {
            $this->record($issue, $edited);

            return $this->get($issue->uid);
        }

        return $this->transition(
            $issue,
            IssueState::Draft,
            $user,
            [...$edited, 'approved_by' => 0, 'approved_at' => 0, 'content_hash' => '', 'html_snapshot' => '', 'text_snapshot' => '', 'last_error' => ''],
            $issue->approvedAt === null ? LogAction::StateChanged : LogAction::ApprovalWithdrawn,
        );
    }

    /**
     * The send date alone. It keeps the state, but is closed once Brevo has it.
     *
     * @throws NotEditableException
     */
    public function sendDateChanged(Issue $issue, int $timestamp): Issue
    {
        $issue = $this->get($issue->uid);
        if (!$issue->state->isEditable()) {
            throw NotEditableException::inState($issue->uid, $issue->state);
        }

        return $this->record($issue, ['send_at' => $timestamp]);
    }

    /**
     * Writes columns that say what happened, without a change of state: a test mail, an error,
     * statistics, the id of the campaign. Not for content.
     *
     * @param array<string, int|string|array<mixed>|null> $fields
     * @param array<string, mixed> $detail
     */
    public function record(Issue $issue, array $fields, ?LogAction $action = null, int $user = 0, array $detail = []): Issue
    {
        if (array_key_exists('state', $fields)) {
            throw new \InvalidArgumentException('The state changes through transition() only.', 1766180122);
        }
        $connection = $this->connection();

        return $connection->transactional(function () use ($connection, $issue, $fields, $action, $user, $detail): Issue {
            $connection->update(self::TABLE, [...$fields, 'tstamp' => time()], ['uid' => $issue->uid]);
            if ($action !== null) {
                $this->log->add($issue->uid, $issue->pid, $action, $user, $detail);
            }

            return $this->get($issue->uid);
        });
    }

    public function read(int $uid): ?Issue
    {
        $row = $this->connection()->select(['*'], self::TABLE, ['uid' => $uid, 'deleted' => 0])->fetchAssociative();

        return is_array($row) ? Issue::fromRow(Cast::map($row)) : null;
    }

    public function get(int $uid): Issue
    {
        return $this->read($uid) ?? throw new \OutOfBoundsException(sprintf('There is no newsletter issue %d.', $uid), 1766180123);
    }

    private function connection(): Connection
    {
        return $this->connectionPool->getConnectionForTable(self::TABLE);
    }
}
