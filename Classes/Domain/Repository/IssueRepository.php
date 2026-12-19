<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Repository;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use Webconsulting\WebconNewsletter\Domain\Dto\SourceSelection;
use Webconsulting\WebconNewsletter\Domain\Enum\IssueState;
use Webconsulting\WebconNewsletter\Domain\Enum\LogAction;
use Webconsulting\WebconNewsletter\Domain\Exception\NotEditableException;
use Webconsulting\WebconNewsletter\Domain\IssueStateMachine;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * Reads issues and changes their content. Permissions are the caller's business. The state is not
 * changed here but in IssueStateMachine.
 */
readonly class IssueRepository
{
    public const string TABLE = 'tx_webconnewsletter_issue';

    /** Columns an editor's change may write. Each change withdraws an approval. */
    private const array CONTENT_COLUMNS = [
        'title', 'occasion', 'sys_language_uid', 'issue_date', 'send_at', 'subject', 'preheader', 'intro', 'sources',
        'list_ids', 'segment_ids', 'exclusion_list_ids', 'sender_id', 'reply_to', 'consent_confirmed_by',
        'consent_confirmed_at', 'preset',
    ];

    public function __construct(
        private ConnectionPool $connectionPool,
        private IssueStateMachine $stateMachine,
        private LogRepository $log,
    ) {}

    public function find(int $uid): ?Issue
    {
        return $this->stateMachine->read($uid);
    }

    /**
     * @return list<Issue> newest first
     */
    public function findBySite(string $siteIdentifier, ?IssueState $state = null): array
    {
        $where = ['site_identifier' => $siteIdentifier];
        if ($state !== null) {
            $where['state'] = $state->value;
        }

        return $this->query($where);
    }

    /**
     * @return list<Issue> newest first
     */
    public function findByState(IssueState $state): array
    {
        return $this->query(['state' => $state->value]);
    }

    /** The name of an issue is unique within its site. */
    public function isTitleTaken(string $siteIdentifier, string $title, int $exceptUid = 0): bool
    {
        foreach ($this->query(['site_identifier' => $siteIdentifier, 'title' => $title]) as $issue) {
            if ($issue->uid !== $exceptUid) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $fields content columns, see update()
     */
    public function create(string $siteIdentifier, int $pid, array $fields, int $user): Issue
    {
        $now = time();
        $connection = $this->connection();

        return $connection->transactional(function () use ($connection, $siteIdentifier, $pid, $fields, $user, $now): Issue {
            $connection->insert(self::TABLE, [
                ...$this->columns($fields),
                'pid' => $pid,
                'crdate' => $now,
                'tstamp' => $now,
                'cruser_id' => $user,
                'edited_by' => $user,
                'edited_at' => $now,
                'site_identifier' => $siteIdentifier,
                'state' => IssueState::Draft->value,
            ]);
            $uid = (int)$connection->lastInsertId();
            $this->log->add($uid, $pid, LogAction::Created, $user);

            return $this->stateMachine->get($uid);
        });
    }

    /**
     * Writes an editor's change. An approved or handed-over issue goes back to "draft" with it.
     * Values that are the same as before are no change. A new send date alone is no change of the mail:
     * it is often set in step 7, after the approval, and keeps the state.
     *
     * @param array<string, mixed> $fields column => value. Dates may be \DateTimeInterface, "sources" a
     *                                     list of SourceSelection, id lists plain arrays
     *
     * @throws NotEditableException
     */
    public function update(Issue $issue, array $fields, int $user): Issue
    {
        $columns = $this->columns($fields);
        $current = $this->connection()->select(array_keys($columns) ?: ['uid'], self::TABLE, ['uid' => $issue->uid])->fetchAssociative() ?: [];
        $changed = array_filter(
            $columns,
            static fn(mixed $value, string $column): bool => is_array($value)
                ? Cast::json($current[$column] ?? null) != $value
                : Cast::string($current[$column] ?? '') !== Cast::string($value),
            ARRAY_FILTER_USE_BOTH,
        );
        if ($changed === []) {
            return $issue;
        }
        $connection = $this->connection();

        return $connection->transactional(function () use ($connection, $issue, $changed, $user): Issue {
            if (array_keys($changed) === ['send_at']) {
                return $this->stateMachine->sendDateChanged($issue, Cast::int($changed['send_at']));
            }
            $issue = $this->stateMachine->contentChanged($issue, $user);
            $connection->update(self::TABLE, $changed, ['uid' => $issue->uid]);

            return $this->stateMachine->get($issue->uid);
        });
    }

    /** Drafts only. The row stays in the database, marked as deleted. */
    public function delete(Issue $issue): void
    {
        if ($issue->state !== IssueState::Draft) {
            throw NotEditableException::inState($issue->uid, $issue->state);
        }
        $this->connection()->update(self::TABLE, ['deleted' => 1, 'tstamp' => time()], ['uid' => $issue->uid, 'state' => IssueState::Draft->value]);
    }

    /**
     * @param array<string, int|string> $where
     *
     * @return list<Issue>
     */
    private function query(array $where): array
    {
        $rows = $this->connection()
            ->select(['*'], self::TABLE, [...$where, 'deleted' => 0], [], ['crdate' => 'DESC', 'uid' => 'DESC'])
            ->fetchAllAssociative();

        return array_map(static fn(array $row): Issue => Issue::fromRow(Cast::map($row)), $rows);
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    private function columns(array $fields): array
    {
        $unknown = array_diff(array_keys($fields), self::CONTENT_COLUMNS);
        if ($unknown !== []) {
            throw new \InvalidArgumentException('Not a content column of an issue: ' . implode(', ', $unknown), 1766180120);
        }
        $columns = [];
        foreach ($fields as $column => $value) {
            $columns[$column] = match (true) {
                $column === 'issue_date' && $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
                $value instanceof \DateTimeInterface => $value->getTimestamp(),
                $column === 'sources' => array_map(static fn(mixed $row): mixed => $row instanceof SourceSelection ? $row->toArray() : $row, Cast::list($value)),
                in_array($column, ['send_at', 'consent_confirmed_at'], true) => Cast::int($value),
                default => $value,
            };
        }

        return $columns;
    }

    private function connection(): Connection
    {
        return $this->connectionPool->getConnectionForTable(self::TABLE);
    }
}
