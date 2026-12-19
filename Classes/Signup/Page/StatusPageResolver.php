<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup\Page;

use Psr\Http\Message\UriInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Routing\InvalidRouteArgumentsException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Webconsulting\WebconNewsletter\Configuration\MasterDataFactory;
use Webconsulting\WebconNewsletter\Domain\Enum\StatusPage;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * The address of a status page, in three steps: the page of the master data, the page with the
 * shipped slug, the extension's own plain answer. So a sign-up never ends on a dead link.
 *
 * Every form asks here where to send its visitor: uri($site, $languageId, $result->statusPage).
 */
#[Autoconfigure(public: true)]
readonly class StatusPageResolver
{
    /** Below the base of the language. The status follows. */
    public const string BUILT_IN_PATH = '/_newsletter/status/';

    public function __construct(
        private MasterDataFactory $masterDataFactory,
        private ConnectionPool $connectionPool,
        private SiteFinder $siteFinder,
    ) {}

    public function uri(Site $site, int $languageId, StatusPage $statusPage): UriInterface
    {
        try {
            $language = $site->getLanguageById($languageId);
        } catch (\InvalidArgumentException) {
            $language = $site->getDefaultLanguage();
        }
        $uid = $this->pageUid($site, $statusPage);
        // Without fallback a missing translation is a "page not found".
        if ($uid > 0 && ($language->getLanguageId() === 0 || $language->getFallbackType() === 'fallback' || $this->isTranslated($uid, $language->getLanguageId()))) {
            try {
                return $site->getRouter()->generateUri($uid, ['_language' => $language]);
            } catch (InvalidRouteArgumentsException) {
                // The built-in answer needs no page.
            }
        }
        $base = $language->getBase();

        return $base->withPath(rtrim($base->getPath(), '/') . self::BUILT_IN_PATH . $statusPage->value);
    }

    /** The visible page for a status, 0 when the site has none. */
    public function pageUid(Site $site, StatusPage $statusPage): int
    {
        $uid = $this->masterDataFactory->forSite($site)->signup->page($statusPage);
        if ($uid > 0 && $this->isVisible($uid)) {
            return $uid;
        }

        return $this->findBySlug($site, $statusPage->slug());
    }

    /** Which status a page stands for, null for every other page. */
    public function statusOf(Site $site, int $pageUid, string $slug): ?StatusPage
    {
        $signup = $this->masterDataFactory->forSite($site)->signup;
        foreach (StatusPage::cases() as $statusPage) {
            if ($signup->page($statusPage) === $pageUid || $statusPage->slug() === $slug) {
                return $statusPage;
            }
        }

        return null;
    }

    private function findBySlug(Site $site, string $slug): int
    {
        $query = $this->connectionPool->getQueryBuilderForTable('pages');
        $query->setRestrictions(GeneralUtility::makeInstance(FrontendRestrictionContainer::class));
        $rows = $query->select('uid')->from('pages')->where(
            $query->expr()->eq('slug', $query->createNamedParameter($slug)),
            $query->expr()->eq('sys_language_uid', 0),
        )->orderBy('uid')->executeQuery()->fetchFirstColumn();
        foreach ($rows as $row) {
            $uid = Cast::int($row);
            try {
                if ($this->siteFinder->getSiteByPageId($uid)->getIdentifier() === $site->getIdentifier()) {
                    return $uid;
                }
            } catch (SiteNotFoundException) {
                continue;
            }
        }

        return 0;
    }

    private function isVisible(int $uid): bool
    {
        $query = $this->connectionPool->getQueryBuilderForTable('pages');
        $query->setRestrictions(GeneralUtility::makeInstance(FrontendRestrictionContainer::class));

        return Cast::int($query->count('uid')->from('pages')->where(
            $query->expr()->eq('uid', $query->createNamedParameter($uid, Connection::PARAM_INT)),
        )->executeQuery()->fetchOne()) > 0;
    }

    private function isTranslated(int $uid, int $languageId): bool
    {
        $query = $this->connectionPool->getQueryBuilderForTable('pages');
        $query->setRestrictions(GeneralUtility::makeInstance(FrontendRestrictionContainer::class));

        return Cast::int($query->count('uid')->from('pages')->where(
            $query->expr()->eq('l10n_parent', $query->createNamedParameter($uid, Connection::PARAM_INT)),
            $query->expr()->eq('sys_language_uid', $query->createNamedParameter($languageId, Connection::PARAM_INT)),
        )->executeQuery()->fetchOne()) > 0;
    }
}
