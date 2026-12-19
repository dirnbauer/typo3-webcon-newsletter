<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Repository;

use TYPO3\CMS\Core\Database\ConnectionPool;
use Webconsulting\WebconNewsletter\Domain\Enum\LogAction;
use Webconsulting\WebconNewsletter\Domain\Model\LogEntry;
use Webconsulting\WebconNewsletter\Support\Cast;

/** The timeline of an issue. No addresses of recipients, no keys, no full answers of Brevo. */
readonly class LogRepository
{
    public const string TABLE = 'tx_webconnewsletter_log';

    public function __construct(
        private ConnectionPool $connectionPool,
    ) {}

    /**
     * @param int $user uid in be_users, 0 for a command
     * @param array<string, mixed> $detail
     */
    public function add(int $issueUid, int $pid, LogAction $action, int $user, array $detail = []): void
    {
        $this->connectionPool->getConnectionForTable(self::TABLE)->insert(self::TABLE, [
            'pid' => $pid,
            'crdate' => time(),
            'tstamp' => time(),
            'issue' => $issueUid,
            'be_user' => $user,
            'action' => $action->value,
            'detail' => $detail,
        ]);
    }

    /**
     * @return list<LogEntry> newest first
     */
    public function findByIssue(int $issueUid): array
    {
        $rows = $this->connectionPool->getConnectionForTable(self::TABLE)
            ->select(['*'], self::TABLE, ['issue' => $issueUid], [], ['uid' => 'DESC'])
            ->fetchAllAssociative();

        return array_map(static fn(array $row): LogEntry => LogEntry::fromRow(Cast::map($row)), $rows);
    }
}
