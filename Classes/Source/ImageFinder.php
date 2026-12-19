<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Source;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\FileType;
use Webconsulting\WebconNewsletter\Support\Cast;

/** The first image of a record, from the references in the live workspace. */
readonly class ImageFinder
{
    public function __construct(
        private ConnectionPool $connectionPool,
    ) {}

    /**
     * @param list<int> $uids the translation first, then the original: the first with an image counts
     *
     * @return int uid in sys_file, 0 without an image
     */
    public function first(string $table, string $field, array $uids): int
    {
        foreach (array_unique($uids) as $uid) {
            $query = $this->connectionPool->getQueryBuilderForTable('sys_file_reference');
            $query->getRestrictions()->removeAll();
            $rows = $query->select('reference.*')
                ->from('sys_file_reference', 'reference')
                ->join('reference', 'sys_file', 'file', $query->expr()->eq('file.uid', $query->quoteIdentifier('reference.uid_local')))
                ->where(
                    $query->expr()->eq('reference.tablenames', $query->createNamedParameter($table)),
                    $query->expr()->eq('reference.fieldname', $query->createNamedParameter($field)),
                    $query->expr()->eq('reference.uid_foreign', $query->createNamedParameter($uid, Connection::PARAM_INT)),
                    $query->expr()->eq('reference.deleted', 0),
                    $query->expr()->eq('reference.hidden', 0),
                    $query->expr()->eq('reference.t3ver_wsid', 0),
                    $query->expr()->eq('file.type', FileType::IMAGE->value),
                    $query->expr()->eq('file.missing', 0),
                )
                ->orderBy('reference.sorting_foreign')
                ->addOrderBy('reference.uid')
                ->executeQuery()
                ->fetchAllAssociative();
            // News marks the images meant for lists.
            usort($rows, static fn(array $a, array $b): int => (Cast::int($b['showinpreview'] ?? 0) > 0) <=> (Cast::int($a['showinpreview'] ?? 0) > 0));
            if ($rows !== []) {
                return Cast::int($rows[0]['uid_local']);
            }
        }

        return 0;
    }
}
