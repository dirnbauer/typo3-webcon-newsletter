<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Source;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use Webconsulting\WebconNewsletter\Domain\Dto\Candidate;
use Webconsulting\WebconNewsletter\Domain\Dto\EarlierUse;
use Webconsulting\WebconNewsletter\Domain\Enum\IssueState;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * Finds the records that were part of an issue readers already have, or will have: sent, or
 * scheduled. Editions in another language go to other readers and do not count.
 */
readonly class EarlierIssueLookup
{
    public function __construct(
        private ConnectionPool $connectionPool,
    ) {}

    /**
     * @param list<Candidate> $candidates
     *
     * @return array<string, EarlierUse> the latest use by Candidate::key()
     */
    public function find(Issue $issue, array $candidates): array
    {
        $uids = array_values(array_unique(array_map(static fn(Candidate $candidate): int => $candidate->uid, $candidates)));
        if ($uids === []) {
            return [];
        }
        $query = $this->connectionPool->getQueryBuilderForTable('tx_webconnewsletter_item');
        $query->getRestrictions()->removeAll();
        $rows = $query->select('item.record_table', 'item.record_uid', 'issue.uid', 'issue.title', 'issue.issue_date')
            ->from('tx_webconnewsletter_item', 'item')
            ->join('item', 'tx_webconnewsletter_issue', 'issue', $query->expr()->eq('issue.uid', $query->quoteIdentifier('item.issue')))
            ->where(
                $query->expr()->in('item.record_uid', $query->createNamedParameter($uids, Connection::PARAM_INT_ARRAY)),
                $query->expr()->eq('item.deleted', 0),
                $query->expr()->eq('item.excluded', 0),
                $query->expr()->eq('issue.deleted', 0),
                $query->expr()->neq('issue.uid', $query->createNamedParameter($issue->uid, Connection::PARAM_INT)),
                $query->expr()->eq('issue.site_identifier', $query->createNamedParameter($issue->siteIdentifier)),
                $query->expr()->eq('issue.sys_language_uid', $query->createNamedParameter($issue->languageId, Connection::PARAM_INT)),
                $query->expr()->in('issue.state', $query->createNamedParameter([IssueState::Sent->value, IssueState::Scheduled->value], Connection::PARAM_STR_ARRAY)),
            )
            ->orderBy('issue.issue_date')
            ->addOrderBy('issue.uid')
            ->executeQuery()
            ->fetchAllAssociative();
        $uses = [];
        foreach ($rows as $row) {
            $uses[Cast::string($row['record_table']) . ':' . Cast::int($row['record_uid'])] = new EarlierUse(
                Cast::int($row['uid']),
                Cast::string($row['title']),
                new \DateTimeImmutable(substr(Cast::string($row['issue_date']), 0, 10) . ' 12:00:00'),
            );
        }

        return $uses;
    }
}
