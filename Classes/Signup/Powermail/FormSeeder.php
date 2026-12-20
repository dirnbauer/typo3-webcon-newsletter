<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup\Powermail;

use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Configuration\FlexForm\FlexFormTools;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Webconsulting\WebconNewsletter\Configuration\MasterData;
use Webconsulting\WebconNewsletter\Signup\ConsentTextProvider;
use Webconsulting\WebconNewsletter\Signup\Page\PageSeeder;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * Creates a page with the sample form "Newsletter sign-up (Brevo)". Found again by the slug of the
 * page; a page that exists is never changed.
 */
readonly class FormSeeder
{
    public const string SLUG = '/newsletter/sign-up';

    private const string FORM = 'tx_powermail_domain_model_form';
    private const string PAGE = 'tx_powermail_domain_model_page';
    private const string FIELD = 'tx_powermail_domain_model_field';
    private const string TEXTS = __DIR__ . '/../../../Resources/Private/Seed/PowermailForm/';

    public function __construct(
        private ConnectionPool $connectionPool,
        private SiteFinder $siteFinder,
        private ConsentTextProvider $consentTextProvider,
        private FlexFormTools $flexFormTools,
    ) {}

    /**
     * @return array{page: int, created: bool}
     */
    public function seed(Site $site): array
    {
        $page = $this->findPage($site, self::SLUG);
        if ($page !== 0) {
            return ['page' => $page, 'created' => false];
        }
        $texts = $this->texts($site, 0);
        $page = $this->process(['pages' => ['NEWpage' => [
            'pid' => $this->findPage($site, PageSeeder::PARENT_SLUG) ?: $site->getRootPageId(),
            'doktype' => 1,
            'title' => $texts['title'],
            'description' => $texts['lead'],
            'slug' => self::SLUG,
            'hidden' => 0,
            ...PageSeeder::FLAGS,
        ]]], 'NEWpage');
        $captcha = ExtensionManagementUtility::isLoaded('friendlycaptcha_official') ? 'friendlycaptcha' : 'captcha';
        $fields = [
            'NEWemail' => ['type' => 'input', 'marker' => 'email', 'title' => $texts['email'], 'validation' => 1, 'mandatory' => 1, 'sender_email' => 1, 'autocomplete_token' => 'email'],
            'NEWconsent' => ['type' => 'check', 'marker' => 'newsletter', 'title' => $texts['consent'], 'settings' => self::option($texts['consentText']), 'description' => $texts['purpose'], 'mandatory' => 1],
            'NEWcaptcha' => ['type' => $captcha, 'marker' => 'captcha', 'title' => $texts['captcha'], 'mandatory' => $captcha === 'captcha' ? 1 : 0],
            'NEWsubmit' => ['type' => 'submit', 'marker' => 'submit', 'title' => $texts['submit']],
        ];
        $form = $this->process([
            self::FORM => ['NEWform' => ['pid' => $page, 'title' => $texts['title'], 'pages' => 'NEWstep']],
            self::PAGE => ['NEWstep' => ['pid' => $page, 'title' => $texts['step'], 'fields' => implode(',', array_keys($fields))]],
            self::FIELD => array_map(static fn(array $field): array => ['pid' => $page, 'own_marker_select' => 1, ...$field], $fields),
        ], 'NEWform');
        $plugin = $this->process(['tt_content' => ['NEWplugin' => [
            'pid' => $page,
            'colPos' => 0,
            'CType' => 'powermail_pi1',
            'header' => $texts['title'],
            'header_layout' => 100,
            // As text: an array would lose the fields that Powermail adds for the form in the backend only.
            'pi_flexform' => $this->flexForm(['form' => $form, 'confirmation' => 0, 'optin' => 0, 'moresteps' => 0, 'newsletter' => 1, 'newsletterList' => 0, 'newsletterEmail' => 'email', 'newsletterConsent' => 'newsletter', 'newsletterOnly' => 1]),
        ]]], 'NEWplugin');
        foreach ($site->getAllLanguages() as $language) {
            if ($language->getLanguageId() > 0 && in_array($language->getLocale()->getLanguageCode(), MasterData::LANGUAGES, true)) {
                $this->translate($site, $language->getLanguageId(), $page, $form, $plugin);
            }
        }

        return ['page' => $page, 'created' => true];
    }

    private function translate(Site $site, int $languageId, int $page, int $form, int $plugin): void
    {
        $texts = $this->texts($site, $languageId);
        $this->process(['pages' => ['NEWpage' => [
            ...$this->select('pages', ['uid' => $page], ['pid', 'doktype'])[0],
            'sys_language_uid' => $languageId,
            'l10n_parent' => $page,
            'l10n_source' => $page,
            'title' => $texts['title'],
            'description' => $texts['lead'],
            'slug' => self::SLUG,
            'hidden' => 0,
            ...PageSeeder::FLAGS,
        ]]], 'NEWpage');
        // Takes the steps and fields of the form along.
        $this->localize(self::FORM, $form, $languageId);
        $this->localize('tt_content', $plugin, $languageId);
        $data = [
            self::FORM => [$this->translation(self::FORM, 'l10n_parent', $form, $languageId) => ['title' => $texts['title']]],
            'tt_content' => [$this->translation('tt_content', 'l18n_parent', $plugin, $languageId) => ['header' => $texts['title'], 'hidden' => 0]],
        ];
        foreach ($this->select(self::PAGE, ['pid' => $page, 'sys_language_uid' => $languageId], ['uid']) as $step) {
            $data[self::PAGE][Cast::int($step['uid'])] = ['title' => $texts['step']];
        }
        foreach ($this->select(self::FIELD, ['pid' => $page, 'sys_language_uid' => $languageId], ['uid', 'type']) as $field) {
            $data[self::FIELD][Cast::int($field['uid'])] = match ($field['type']) {
                'input' => ['title' => $texts['email']],
                'check' => ['title' => $texts['consent'], 'settings' => self::option($texts['consentText']), 'description' => $texts['purpose']],
                'submit' => ['title' => $texts['submit']],
                default => ['title' => $texts['captcha']],
            };
        }
        $this->process($data);
    }

    /**
     * @return array<string, string>
     */
    private function texts(Site $site, int $languageId): array
    {
        $code = $site->getLanguageById($languageId)->getLocale()->getLanguageCode();
        $consent = $this->consentTextProvider->forLanguage($site, $languageId);

        return [
            ...array_map(Cast::string(...), Cast::map(Yaml::parseFile(self::TEXTS . (in_array($code, MasterData::LANGUAGES, true) ? $code : 'en') . '.yaml'))),
            'consentText' => $consent->consent,
            'purpose' => $consent->purpose,
        ];
    }

    /** Powermail reads one option per line, as "label|value". */
    private static function option(string $label): string
    {
        return trim((string)preg_replace('/[|\s]+/u', ' ', $label)) . '|1';
    }

    /**
     * @param array<string, int|string> $main
     */
    private function flexForm(array $main): string
    {
        $fields = [];
        foreach ($main as $name => $value) {
            $fields['settings.flexform.main.' . $name] = ['vDEF' => $value];
        }

        return $this->flexFormTools->flexArray2Xml(['data' => ['main' => ['lDEF' => $fields]]]);
    }

    private function findPage(Site $site, string $slug): int
    {
        foreach ($this->select('pages', ['slug' => $slug, 'sys_language_uid' => 0], ['uid']) as $row) {
            try {
                if ($this->siteFinder->getSiteByPageId(Cast::int($row['uid']))->getIdentifier() === $site->getIdentifier()) {
                    return Cast::int($row['uid']);
                }
            } catch (SiteNotFoundException) {
                continue;
            }
        }

        return 0;
    }

    private function translation(string $table, string $parentField, int $uid, int $languageId): int
    {
        return Cast::int($this->select($table, [$parentField => $uid, 'sys_language_uid' => $languageId], ['uid'])[0]['uid'] ?? 0)
            ?: throw new \RuntimeException(sprintf('%s %d was not translated into language %d.', $table, $uid, $languageId), 1766190101);
    }

    private function localize(string $table, int $uid, int $languageId): void
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], [$table => [$uid => ['localize' => $languageId]]]);
        $dataHandler->process_cmdmap();
        self::failOnErrors($dataHandler);
    }

    /**
     * @param array<string, array<int|string, array<string, mixed>>> $data
     */
    private function process(array $data, string $newId = ''): int
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($data, []);
        $dataHandler->process_datamap();
        self::failOnErrors($dataHandler);

        return $newId === '' ? 0 : (Cast::int($dataHandler->substNEWwithIDs[$newId] ?? 0) ?: throw new \RuntimeException('No record was created.', 1766190102));
    }

    private static function failOnErrors(DataHandler $dataHandler): void
    {
        if ($dataHandler->errorLog !== []) {
            throw new \RuntimeException(implode("\n", array_map(Cast::string(...), $dataHandler->errorLog)), 1766190103);
        }
    }

    /**
     * @param array<string, int|string> $where
     * @param list<string> $columns
     *
     * @return list<array<string, mixed>>
     */
    private function select(string $table, array $where, array $columns): array
    {
        $query = $this->connectionPool->getQueryBuilderForTable($table);
        $query->getRestrictions()->removeAll()->add(GeneralUtility::makeInstance(DeletedRestriction::class));
        $query->select(...$columns)->from($table)->where($query->expr()->eq('t3ver_wsid', 0))->orderBy('uid');
        foreach ($where as $column => $value) {
            $query->andWhere($query->expr()->eq($column, $query->createNamedParameter($value, is_int($value) ? Connection::PARAM_INT : Connection::PARAM_STR)));
        }

        return array_map(Cast::map(...), $query->executeQuery()->fetchAllAssociative());
    }
}
