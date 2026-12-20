<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend\MasterData;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use Webconsulting\WebconNewsletter\Support\Cast;

/** Finds the content elements on a site's pages that can hold a sign-up form. */
readonly class SiteContent
{
    public function __construct(
        private ConnectionPool $connectionPool,
        private SiteFinder $siteFinder,
    ) {}

    /**
     * The visible live elements of the given types, in page order. A translation belongs to its
     * original and is not listed again.
     *
     * @param non-empty-list<string> $types
     * @return list<array<string, mixed>>
     */
    public function elements(Site $site, array $types): array
    {
        $query = $this->connectionPool->getQueryBuilderForTable('tt_content');
        $rows = $query->select('*')->from('tt_content')->where(
            $query->expr()->in('CType', $query->createNamedParameter($types, Connection::PARAM_STR_ARRAY)),
            $query->expr()->eq('t3ver_wsid', 0),
            $query->expr()->eq('l18n_parent', 0),
        )->orderBy('pid')->addOrderBy('sorting')->executeQuery()->fetchAllAssociative();

        return array_values(array_filter($rows, fn(array $row): bool => $this->isOn($site, Cast::int($row['pid']))));
    }

    private function isOn(Site $site, int $pid): bool
    {
        try {
            return $this->siteFinder->getSiteByPageId($pid)->getIdentifier() === $site->getIdentifier();
        } catch (SiteNotFoundException) {
            return false;
        }
    }
}
