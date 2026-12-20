<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Repository;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use Webconsulting\WebconNewsletter\Domain\Dto\Candidate;
use Webconsulting\WebconNewsletter\Domain\Enum\LogAction;
use Webconsulting\WebconNewsletter\Domain\Enum\TextSource;
use Webconsulting\WebconNewsletter\Domain\IssueStateMachine;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Model\IssueItem;
use Webconsulting\WebconNewsletter\Support\Cast;

/** The items of an issue. Every change of something the mail shows withdraws an approval. */
readonly class ItemRepository
{
    public const string TABLE = 'tx_webconnewsletter_item';

    /** Columns update() may write. Those of the AI draft are not part of the mail. */
    private const array CONTENT_COLUMNS = ['title', 'text', 'text_source', 'show_image', 'image_file', 'ai_image_file', 'ai_image_alt', 'url', 'excluded'];
    private const array DRAFT_COLUMNS = ['ai_draft', 'ai_state', 'ai_model', 'ai_generated_at', 'ai_accepted_by', 'ai_accepted_at'];

    public function __construct(
        private ConnectionPool $connectionPool,
        private IssueStateMachine $stateMachine,
        private LogRepository $log,
    ) {}

    /**
     * @return list<IssueItem> in sending order
     */
    public function findByIssue(int $issueUid, bool $withExcluded = true): array
    {
        $where = ['issue' => $issueUid, 'deleted' => 0];
        if (!$withExcluded) {
            $where['excluded'] = 0;
        }
        $rows = $this->connection()->select(['*'], self::TABLE, $where, [], ['sorting' => 'ASC', 'uid' => 'ASC'])->fetchAllAssociative();

        return array_map(static fn(array $row): IssueItem => IssueItem::fromRow(Cast::map($row)), $rows);
    }

    public function find(int $uid): ?IssueItem
    {
        $row = $this->connection()->select(['*'], self::TABLE, ['uid' => $uid, 'deleted' => 0])->fetchAssociative();

        return is_array($row) ? IssueItem::fromRow(Cast::map($row)) : null;
    }

    /**
     * Stores the result of "Collect". A record that is already part of the issue keeps the editor's
     * title, text and place; new ones go to the end, vanished ones are removed.
     *
     * @param list<Candidate> $candidates the included ones
     * @param list<string> $excludedKeys Candidate::key() of the rows the editor unchecked
     *
     * @return list<IssueItem>
     */
    public function saveCandidates(Issue $issue, array $candidates, array $excludedKeys, int $user): array
    {
        $existing = [];
        foreach ($this->findByIssue($issue->uid) as $item) {
            $existing[$item->key()] = $item;
        }
        $connection = $this->connection();
        $connection->transactional(function () use ($connection, $issue, $candidates, $excludedKeys, $existing, $user): void {
            $this->stateMachine->contentChanged($issue, $user);
            $sorting = max([0, ...array_map(static fn(IssueItem $item): int => $item->sorting, array_values($existing))]);
            $now = time();
            foreach ($candidates as $candidate) {
                $excluded = in_array($candidate->key(), $excludedKeys, true) ? 1 : 0;
                $item = $existing[$candidate->key()] ?? null;
                unset($existing[$candidate->key()]);
                if ($item !== null) {
                    $connection->update(self::TABLE, [
                        'tstamp' => $now,
                        ...($item->picture() === 0 && $candidate->imageFileUid > 0
                            ? ['image_file' => $candidate->imageFileUid, 'show_image' => 1] : []),
                        'origin' => $candidate->origin,
                        'url' => $candidate->url,
                        'record_date' => $candidate->date?->getTimestamp() ?? 0,
                        'excluded' => $excluded,
                    ], ['uid' => $item->uid]);
                    continue;
                }
                $sorting += 10;
                $connection->insert(self::TABLE, [
                    'pid' => $issue->pid,
                    'crdate' => $now,
                    'tstamp' => $now,
                    'issue' => $issue->uid,
                    'sorting' => $sorting,
                    'source' => $candidate->source,
                    'record_table' => $candidate->table,
                    'record_uid' => $candidate->uid,
                    'origin' => $candidate->origin,
                    'title' => mb_substr($candidate->title, 0, 120),
                    'text' => $candidate->text,
                    'text_source' => $candidate->text === '' ? TextSource::None->value : $candidate->textSource->value,
                    'show_image' => $candidate->imageFileUid > 0 ? 1 : 0,
                    'image_file' => $candidate->imageFileUid,
                    'url' => $candidate->url,
                    'record_date' => $candidate->date?->getTimestamp() ?? 0,
                    'excluded' => $excluded,
                ]);
            }
            foreach ($existing as $item) {
                $connection->update(self::TABLE, ['deleted' => 1, 'tstamp' => $now], ['uid' => $item->uid]);
            }
            $this->log->add($issue->uid, $issue->pid, LogAction::Collected, $user, ['included' => count($candidates) - count($excludedKeys), 'excluded' => count($excludedKeys)]);
        });

        return $this->findByIssue($issue->uid);
    }

    /**
     * @param array<string, int|string|bool> $fields
     */
    public function update(Issue $issue, IssueItem $item, array $fields, int $user): IssueItem
    {
        $unknown = array_diff(array_keys($fields), self::CONTENT_COLUMNS, self::DRAFT_COLUMNS);
        if ($unknown !== []) {
            throw new \InvalidArgumentException('Not a column of an item an editor changes: ' . implode(', ', $unknown), 1766180121);
        }
        $fields = array_map(static fn(int|string|bool $value): int|string => is_bool($value) ? (int)$value : $value, $fields);
        $connection = $this->connection();
        $current = $connection->select(['*'], self::TABLE, ['uid' => $item->uid, 'issue' => $issue->uid])->fetchAssociative() ?: [];
        $changed = array_filter($fields, static fn(int|string $value, string $column): bool => Cast::string($current[$column] ?? '') !== (string)$value, ARRAY_FILTER_USE_BOTH);
        if ($changed === []) {
            return $item;
        }
        $connection->transactional(function () use ($connection, $issue, $item, $changed, $user): void {
            if (array_intersect(array_keys($changed), self::CONTENT_COLUMNS) !== []) {
                $this->stateMachine->contentChanged($issue, $user);
            }
            $connection->update(self::TABLE, [...$changed, 'tstamp' => time()], ['uid' => $item->uid, 'issue' => $issue->uid]);
        });

        return $this->find($item->uid) ?? $item;
    }

    public function remove(Issue $issue, IssueItem $item, int $user): void
    {
        $connection = $this->connection();
        $connection->transactional(function () use ($connection, $issue, $item, $user): void {
            $this->stateMachine->contentChanged($issue, $user);
            $connection->update(self::TABLE, ['deleted' => 1, 'tstamp' => time()], ['uid' => $item->uid, 'issue' => $issue->uid]);
        });
    }

    /**
     * Moves an item one place among the items that are sent.
     *
     * @return list<IssueItem> all items in their new order
     */
    public function move(Issue $issue, IssueItem $item, bool $up, int $user): array
    {
        $items = $this->findByIssue($issue->uid, false);
        $at = array_search($item->uid, array_map(static fn(IssueItem $entry): int => $entry->uid, $items), true);
        $other = $at === false ? null : ($items[$up ? $at - 1 : $at + 1] ?? null);
        if ($other !== null) {
            $connection = $this->connection();
            $connection->transactional(function () use ($connection, $issue, $item, $other, $user): void {
                $this->stateMachine->contentChanged($issue, $user);
                $connection->update(self::TABLE, ['sorting' => $other->sorting], ['uid' => $item->uid]);
                $connection->update(self::TABLE, ['sorting' => $item->sorting], ['uid' => $other->uid]);
            });
        }

        return $this->findByIssue($issue->uid);
    }

    private function connection(): Connection
    {
        return $this->connectionPool->getConnectionForTable(self::TABLE);
    }
}
