<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup\Page;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Webconsulting\WebconNewsletter\Domain\Enum\StatusPage;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * Creates the status pages through the DataHandler. A page that exists is found by its slug and
 * never changed: its texts belong to the editors.
 *
 * @phpstan-import-type Element from PageBlueprint
 */
readonly class PageSeeder
{
    public const string PARENT_SLUG = '/newsletter';

    /** Not in menus, not in Solr, not in the sitemap, not in search engines. */
    public const array FLAGS = ['nav_hide' => 1, 'no_search' => 1, 'no_index' => 1, 'no_follow' => 1];

    public function __construct(
        private ConnectionPool $connectionPool,
        private SiteFinder $siteFinder,
        private PageTexts $pageTexts,
        private PageBlueprint $blueprint,
    ) {}

    /**
     * @param array<string, string> $links typolinks for "contact", "articles" and "profile"
     *
     * @return array{pages: array<string, int>, created: list<string>} status => uid, and the slugs of new pages
     */
    public function seed(Site $site, array $links): array
    {
        $created = [];
        $texts = $this->texts($site, $site->getDefaultLanguage());
        $parent = $this->find($site, self::PARENT_SLUG);
        $isNewParent = $parent === 0;
        if ($isNewParent) {
            $parent = $this->createPage($site->getRootPageId(), self::PARENT_SLUG, Cast::string($texts['parent'] ?? ''), '');
            $created[] = self::PARENT_SLUG;
        }

        $pages = [];
        $fresh = [];
        foreach (StatusPage::cases() as $statusPage) {
            $uid = $this->find($site, $statusPage->slug());
            if ($uid === 0) {
                $page = PageTexts::of($texts, $statusPage);
                $uid = $this->createPage($parent, $statusPage->slug(), Cast::string($page['title'] ?? ''), Cast::string($page['lead'] ?? ''), $pages === [] ? null : end($pages), $this->blueprint->pageProperties($statusPage));
                $created[] = $statusPage->slug();
                $fresh[] = $statusPage;
            }
            $pages[$statusPage->value] = $uid;
        }
        if ($isNewParent) {
            // Whoever shortens the address arrives at the settings.
            $this->process(['pages' => [$parent => ['doktype' => 4, 'shortcut_mode' => 0, 'shortcut' => $pages[StatusPage::Preferences->value]]]]);
        }

        $this->translatePage($site, $parent, self::PARENT_SLUG, static fn(array $texts): array => [Cast::string($texts['parent'] ?? ''), '']);

        // The pages link each other, so their content comes when all of them exist.
        $links['preferences'] = 't3://page?uid=' . $pages[StatusPage::Preferences->value];
        $links['demo'] = 't3://page?uid=' . $pages[StatusPage::Pending->value] . '&' . DemoNotice::QUERY;
        foreach (StatusPage::cases() as $statusPage) {
            $uid = $pages[$statusPage->value];
            if (in_array($statusPage, $fresh, true)) {
                $this->createElements($uid, $this->blueprint->elements($statusPage, $texts, $links));
            }
            $languages = $this->translatePage($site, $uid, $statusPage->slug(), static function (array $texts) use ($statusPage): array {
                $page = PageTexts::of($texts, $statusPage);

                return [Cast::string($page['title'] ?? ''), Cast::string($page['lead'] ?? '')];
            });
            foreach ($languages as $language) {
                $this->translateElements($uid, $language->getLanguageId(), $this->blueprint->elements($statusPage, $this->texts($site, $language), $links));
            }
        }

        return ['pages' => $pages, 'created' => $created];
    }

    /** Sets the four flags again on the pages and their translations, and nothing else. */
    public function repairProperties(Site $site): int
    {
        $data = [];
        foreach ([self::PARENT_SLUG, ...array_map(static fn(StatusPage $statusPage): string => $statusPage->slug(), StatusPage::cases())] as $slug) {
            $uid = $this->find($site, $slug);
            if ($uid === 0) {
                continue;
            }
            $data[$uid] = self::FLAGS;
            foreach ($this->column('pages', 'uid', ['l10n_parent' => $uid]) as $translation) {
                $data[Cast::int($translation)] = self::FLAGS;
            }
        }
        if ($data !== []) {
            $this->process(['pages' => $data]);
        }

        return count($data);
    }

    private function find(Site $site, string $slug): int
    {
        foreach ($this->column('pages', 'uid', ['slug' => $slug, 'sys_language_uid' => 0]) as $value) {
            $uid = Cast::int($value);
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

    /**
     * @param array<string, int> $properties
     */
    private function createPage(int $parent, string $slug, string $title, string $description, ?int $after = null, array $properties = []): int
    {
        return $this->process(['pages' => ['NEWpage' => [
            'pid' => $after === null ? $parent : -$after,
            'doktype' => 1,
            'title' => $title,
            'description' => $description,
            'slug' => $slug,
            'hidden' => 0,
            ...$properties,
            ...self::FLAGS,
        ]]], 'NEWpage');
    }

    /**
     * @param \Closure(array<string, mixed>): array{string, string} $texts title and description
     *
     * @return list<SiteLanguage> the languages that were missing
     */
    private function translatePage(Site $site, int $uid, string $slug, \Closure $texts): array
    {
        $added = [];
        foreach ($site->getAllLanguages() as $language) {
            $languageId = $language->getLanguageId();
            if ($languageId === 0 || !$this->pageTexts->has($language->getLocale()->getLanguageCode()) || $this->translation('pages', 'l10n_parent', $uid, $languageId) !== 0) {
                continue;
            }
            [$title, $description] = $texts($this->texts($site, $language));
            // Created in one go: "localize" makes up a slug first, and correcting it leaves a redirect behind.
            $this->process(['pages' => ['NEWpage' => [
                ...$this->select('pages', ['uid' => $uid], ['pid', 'doktype', 'shortcut', 'shortcut_mode', 'layout'])[0],
                'sys_language_uid' => $languageId,
                'l10n_parent' => $uid,
                'l10n_source' => $uid,
                'title' => $title,
                'description' => $description,
                'slug' => $slug,
                'hidden' => 0,
                ...self::FLAGS,
            ]]], 'NEWpage');
            $added[] = $language;
        }

        return $added;
    }

    /**
     * @param list<Element> $elements
     */
    private function createElements(int $page, array $elements): void
    {
        $position = $page;
        foreach ($elements as $element) {
            $data = ['tt_content' => ['NEWelement' => [
                'pid' => $position,
                'colPos' => 0,
                'CType' => $element['cType'],
                ...$element['fields'],
                ...self::textFields($element),
            ]]];
            if ($element['collection'] !== null) {
                $children = [];
                foreach (Cast::listOfMaps($element['text']['items'] ?? []) as $index => $item) {
                    $children['NEWitem' . $index] = ['pid' => $page, ...self::itemFields($item)];
                }
                $data['tt_content']['NEWelement'][$element['collection']['column']] = implode(',', array_keys($children));
                $data[$element['collection']['table']] = $children;
            }
            $position = -$this->process($data, 'NEWelement');
        }
    }

    /**
     * Translates the content of a page as long as it is made of the seeded elements. An editor's own
     * composition is left to the editor.
     *
     * @param list<Element> $elements
     */
    private function translateElements(int $page, int $languageId, array $elements): void
    {
        $rows = $this->select('tt_content', ['pid' => $page, 'sys_language_uid' => 0], ['uid', 'CType']);
        if (array_column($rows, 'CType') !== array_column($elements, 'cType')) {
            return;
        }
        foreach ($elements as $index => $element) {
            $uid = Cast::int($rows[$index]['uid']);
            if ($this->translation('tt_content', 'l18n_parent', $uid, $languageId) === 0) {
                $this->command(['tt_content' => [$uid => ['localize' => $languageId]]]);
            }
            $translated = $this->translated('tt_content', 'l18n_parent', $uid, $languageId);
            $data = ['tt_content' => [$translated => [...self::textFields($element), 'hidden' => 0]]];
            if ($element['collection'] !== null) {
                $table = $element['collection']['table'];
                $children = $this->select($table, ['foreign_table_parent_uid' => $uid, 'sys_language_uid' => 0], ['uid']);
                foreach (Cast::listOfMaps($element['text']['items'] ?? []) as $position => $item) {
                    if (isset($children[$position])) {
                        $data[$table][$this->translated($table, 'l10n_parent', Cast::int($children[$position]['uid']), $languageId)] = self::itemFields($item);
                    }
                }
            }
            $this->process($data);
        }
    }

    /**
     * @param Element $element
     *
     * @return array<string, string>
     */
    private static function textFields(array $element): array
    {
        $fields = [];
        foreach ($element['text'] as $name => $value) {
            if (!is_array($value)) {
                $fields[$name] = in_array($name, $element['rich'], true) ? self::paragraph($value) : Cast::string($value);
            }
        }

        return $fields;
    }

    /**
     * @param array<string, mixed> $item
     *
     * @return array<string, string>
     */
    private static function itemFields(array $item): array
    {
        $fields = [];
        foreach ($item as $name => $value) {
            $fields[$name] = in_array($name, ['content', 'description'], true) ? self::paragraph($value) : Cast::string($value);
        }

        return $fields;
    }

    private static function paragraph(mixed $text): string
    {
        return '<p>' . htmlspecialchars(Cast::string($text), ENT_NOQUOTES) . '</p>';
    }

    /**
     * @return array<string, mixed>
     */
    private function texts(Site $site, SiteLanguage $language): array
    {
        return $this->pageTexts->forLanguage($site, $language->getLocale()->getLanguageCode());
    }

    private function translation(string $table, string $parentField, int $uid, int $languageId): int
    {
        return Cast::int($this->column($table, 'uid', [$parentField => $uid, 'sys_language_uid' => $languageId])[0] ?? 0);
    }

    private function translated(string $table, string $parentField, int $uid, int $languageId): int
    {
        return $this->translation($table, $parentField, $uid, $languageId)
            ?: throw new \RuntimeException(sprintf('%s %d was not translated into language %d.', $table, $uid, $languageId), 1766185101);
    }

    /**
     * @param array<string, int|string> $where
     *
     * @return list<mixed>
     */
    private function column(string $table, string $column, array $where): array
    {
        return array_column($this->select($table, $where, [$column]), $column);
    }

    /**
     * Live records, hidden ones too.
     *
     * @param array<string, int|string> $where
     * @param list<string> $columns
     *
     * @return list<array<string, mixed>>
     */
    private function select(string $table, array $where, array $columns): array
    {
        $query = $this->connectionPool->getQueryBuilderForTable($table);
        $query->getRestrictions()->removeAll()->add(GeneralUtility::makeInstance(DeletedRestriction::class));
        $query->select(...$columns)->from($table)->where($query->expr()->eq('t3ver_wsid', 0))->orderBy('sorting')->addOrderBy('uid');
        foreach ($where as $column => $value) {
            $query->andWhere($query->expr()->eq($column, $query->createNamedParameter($value, is_int($value) ? Connection::PARAM_INT : Connection::PARAM_STR)));
        }

        return array_map(Cast::map(...), $query->executeQuery()->fetchAllAssociative());
    }

    /**
     * @param array<string, array<int|string, array<string, mixed>>> $data
     *
     * @return int uid of the record with the given new id, 0 without one
     */
    private function process(array $data, string $newId = ''): int
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($data, []);
        $dataHandler->process_datamap();
        self::failOnErrors($dataHandler);

        return $newId === '' ? 0 : (Cast::int($dataHandler->substNEWwithIDs[$newId] ?? 0) ?: throw new \RuntimeException('No record was created.', 1766185102));
    }

    /**
     * @param array<string, array<int, array<string, int>>> $commands
     */
    private function command(array $commands): void
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], $commands);
        $dataHandler->process_cmdmap();
        self::failOnErrors($dataHandler);
    }

    private static function failOnErrors(DataHandler $dataHandler): void
    {
        if ($dataHandler->errorLog !== []) {
            throw new \RuntimeException(implode("\n", array_map(Cast::string(...), $dataHandler->errorLog)), 1766185103);
        }
    }
}
