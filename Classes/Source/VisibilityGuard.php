<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Source;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Domain\Dto\IssueContext;
use Webconsulting\WebconNewsletter\Domain\Enum\LeftOutReason;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * Reads live records and says whether any visitor can open them when the mail goes out. A
 * recipient has no login, so a record behind a login is left out, as is one without a translation:
 * a fallback language would link to a page in another language.
 */
readonly class VisibilityGuard
{
    /** Frontend group "Hide at login": visible without one. */
    private const int HIDE_AT_LOGIN = -1;

    public function __construct(
        private ConnectionPool $connectionPool,
    ) {}

    /**
     * Live rows, the deleted ones included. Records that exist in a workspace only are not found.
     *
     * @param list<int> $values
     *
     * @return list<array<string, mixed>> in the order of the values, then by the second column
     */
    public function rows(string $table, string $field, array $values, string $orderBy = 'uid', string $direction = 'ASC'): array
    {
        if ($values === []) {
            return [];
        }
        $query = $this->connectionPool->getQueryBuilderForTable($table);
        $query->getRestrictions()->removeAll();
        $rows = $query->select('*')
            ->from($table)
            ->where(
                $query->expr()->in($field, $query->createNamedParameter($values, Connection::PARAM_INT_ARRAY)),
                $query->expr()->eq('t3ver_wsid', 0),
                $query->expr()->eq('t3ver_oid', 0),
            )
            ->orderBy($orderBy, $direction)
            ->addOrderBy('uid', $direction)
            ->executeQuery()
            ->fetchAllAssociative();
        $rows = array_map(Cast::map(...), $rows);
        $order = array_flip($values);
        usort($rows, static fn(array $a, array $b): int => $order[Cast::int($a[$field])] <=> $order[Cast::int($b[$field])]);

        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function row(string $table, int $uid): ?array
    {
        return $this->rows($table, 'uid', [$uid])[0] ?? null;
    }

    /**
     * The translation in the issue's language, or the row itself where it needs none.
     *
     * @param array<string, mixed> $row a record in the default language, in "all languages", or a record
     *                                  of the issue's language that translates no other
     * @param string $parentField the column that names the original
     *
     * @return array<string, mixed>|null
     */
    public function translation(string $table, array $row, int $languageId, string $parentField = 'l10n_parent'): ?array
    {
        $own = Cast::int($row['sys_language_uid'] ?? 0);
        if ($own === $languageId || $own === -1) {
            return $row;
        }
        if ($own !== 0) {
            return null;
        }
        foreach ($this->rows($table, $parentField, [Cast::int($row['uid'])]) as $translation) {
            if (Cast::int($translation['sys_language_uid']) === $languageId && !Cast::bool($translation['deleted'])) {
                return $translation;
            }
        }

        return null;
    }

    /**
     * Why a record cannot be part of the issue, from its own fields.
     *
     * @param array<string, mixed> $row
     */
    public function recordReason(array $row, IssueContext $context): ?LeftOutReason
    {
        if (Cast::bool($row['deleted'] ?? 0) || Cast::bool($row['hidden'] ?? 0)) {
            return LeftOutReason::Hidden;
        }
        $sendDate = $context->sendDate->getTimestamp();
        $end = Cast::int($row['endtime'] ?? 0);
        if (Cast::int($row['starttime'] ?? 0) > $sendDate || ($end !== 0 && $end <= $sendDate)) {
            return LeftOutReason::NotPublished;
        }

        return self::isRestricted($row) ? LeftOutReason::AccessRestricted : null;
    }

    /**
     * The same for a page: what it inherits from the pages above counts, and it has to be part of
     * the site.
     *
     * @param array<string, mixed> $page
     */
    public function pageReason(array $page, IssueContext $context): ?LeftOutReason
    {
        $reason = $this->recordReason($page, $context);
        if ($reason !== null) {
            return $reason;
        }
        $rootline = $this->rootline($page, $context->site);
        if ($rootline === null) {
            return LeftOutReason::NoPublicUrl;
        }
        foreach ($rootline as $parent) {
            if (Cast::bool($parent['deleted'])) {
                return LeftOutReason::Hidden;
            }
            if (Cast::bool($parent['extendToSubpages']) && ($reason = $this->recordReason($parent, $context)) !== null) {
                return $reason;
            }
        }

        return null;
    }

    /**
     * Why a translation cannot be used. A missing or hidden one is no translation.
     *
     * @param array<string, mixed>|null $translation
     */
    public function translationReason(?array $translation, IssueContext $context): ?LeftOutReason
    {
        if ($translation === null) {
            return LeftOutReason::NoTranslation;
        }
        $reason = $this->recordReason($translation, $context);

        return $reason === LeftOutReason::Hidden ? LeftOutReason::NoTranslation : $reason;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function isRestricted(array $row): bool
    {
        foreach (explode(',', Cast::string($row['fe_group'] ?? '')) as $group) {
            $group = Cast::int($group);
            if ($group !== 0 && $group !== self::HIDE_AT_LOGIN) {
                return true;
            }
        }

        return false;
    }

    /**
     * The pages above a page up to the site's root.
     *
     * @param array<string, mixed> $page
     *
     * @return list<array<string, mixed>>|null null when the page is not below the root of the site
     */
    private function rootline(array $page, Site $site): ?array
    {
        $rootline = [];
        $seen = [];
        while (Cast::int($page['uid']) !== $site->getRootPageId()) {
            $pid = Cast::int($page['pid']);
            $parent = $pid === 0 || isset($seen[$pid]) ? null : $this->row('pages', $pid);
            if ($parent === null) {
                return null;
            }
            $seen[$pid] = true;
            $rootline[] = $page = $parent;
        }

        return $rootline;
    }
}
