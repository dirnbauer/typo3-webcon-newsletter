<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend;

use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use Webconsulting\WebconNewsletter\Domain\Repository\IssueRepository;
use Webconsulting\WebconNewsletter\Domain\Repository\ItemRepository;
use Webconsulting\WebconNewsletter\Domain\Repository\LogRepository;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * What the current backend user may do with issues. The checks are the list module's: write access
 * to the three tables and the right to change content on the folder the issues live in.
 */
readonly class Access
{
    private const array TABLES = [IssueRepository::TABLE, ItemRepository::TABLE, LogRepository::TABLE];

    public function __construct(
        private ConnectionPool $connectionPool,
    ) {}

    public function user(): ?BackendUserAuthentication
    {
        $user = $GLOBALS['BE_USER'] ?? null;

        return $user instanceof BackendUserAuthentication && is_array($user->user) ? $user : null;
    }

    public function userId(): int
    {
        return Cast::int($this->user()?->user['uid'] ?? 0);
    }

    public function isLive(): bool
    {
        return ($this->user()->workspace ?? 0) === 0;
    }

    /** One of the options under "Newsletter" in a backend group, or an administrator. */
    public function may(string $permission): bool
    {
        $user = $this->user();

        return $user !== null && ($user->isAdmin() || $user->check('custom_options', 'webcon_newsletter:' . $permission));
    }

    /** Create and change issues that live on this page. */
    public function canEdit(int $pid): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }
        if ($user->isAdmin()) {
            return true;
        }
        foreach (self::TABLES as $table) {
            if (!$user->check('tables_modify', $table)) {
                return false;
            }
        }
        $page = BackendUtility::getRecord('pages', $pid);

        return is_array($page) && $user->doesUserHaveAccess($page, Permission::CONTENT_EDIT);
    }

    /**
     * The backend groups that hold a permission, for "ask somebody in the group …".
     *
     * @return list<string>
     */
    public function groupsWith(string $permission): array
    {
        $query = $this->connectionPool->getQueryBuilderForTable('be_groups');
        $rows = $query->select('title')->from('be_groups')
            ->where($query->expr()->like('custom_options', $query->createNamedParameter('%webcon_newsletter:' . $permission . '%')))
            ->orderBy('title')
            ->executeQuery()->fetchFirstColumn();

        return array_values(array_filter(array_map(Cast::string(...), $rows)));
    }

    /** Name of a backend user for a timeline: the real name, else the login. */
    public function userName(int $uid): string
    {
        if ($uid <= 0) {
            return '';
        }
        $row = BackendUtility::getRecord('be_users', $uid, 'username,realName', '', false);
        $name = trim(Cast::string($row['realName'] ?? ''));

        return $name !== '' ? $name : Cast::string($row['username'] ?? '');
    }
}
