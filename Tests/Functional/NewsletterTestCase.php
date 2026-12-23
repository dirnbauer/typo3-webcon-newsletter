<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional;

use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Webconsulting\WebconNewsletter\Configuration\SiteConfigurationCache;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Repository\IssueRepository;
use Webconsulting\WebconNewsletter\Tests\Support\ScriptedRequestFactory;
use Webconsulting\WebconNewsletter\Transport\TransportFactory;

/**
 * An instance with the newsletter and a site "test" (root page 1, English and German, strict) with
 * the pages of Fixtures/Pages.csv and two backend users: 1 is an administrator, 2 an editor.
 *
 * No test reaches the network: the fixture extension replaces the factory for HTTP requests with one
 * that answers from a list and refuses every call that is not on it.
 */
abstract class NewsletterTestCase extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['extbase', 'fluid', 'frontend', 'workspaces'];

    protected array $testExtensionsToLoad = [
        __DIR__ . '/../..',
        __DIR__ . '/Fixtures/Extensions/newsletter_fixtures',
    ];

    protected array $configurationToUseInTestInstance = [
        'SYS' => ['encryptionKey' => 'webcon-newsletter-functional-tests-0123456789abcdef0123456789abcdef'],
        'MAIL' => ['transport' => 'null'],
    ];

    /** @var array<string, mixed> settings.yaml of the site, as a tree */
    protected array $siteSettings = [];

    /** @var list<string> the second set defines the settings of Desiderio that the newsletter falls back to */
    protected array $siteSets = ['webconsulting/webcon-newsletter', 'webconsulting/newsletter-fixtures'];

    protected function setUp(): void
    {
        parent::setUp();
        // The fixture replaces HTTP. Each test controls the lock independently
        // of the host's environment, including PHP's startup copies.
        unset($_ENV[TransportFactory::LOCK], $_SERVER[TransportFactory::LOCK]);
        putenv(TransportFactory::LOCK);
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Pages.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Users.csv');
        $this->writeSite($this->siteSettings);
        $this->loginAs(1);
    }

    /**
     * @param array<string, mixed> $settings
     */
    protected function writeSite(array $settings, string $base = 'https://newsletter.example/'): void
    {
        $this->get(SiteWriter::class)->write('test', [
            'rootPageId' => 1,
            'base' => $base,
            'websiteTitle' => 'Test site',
            'dependencies' => $this->siteSets,
            'settings' => $settings,
            'languages' => [
                ['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/', 'flag' => 'us'],
                ['languageId' => 1, 'title' => 'Deutsch', 'locale' => 'de_AT.UTF-8', 'base' => '/de/', 'flag' => 'at', 'fallbackType' => 'strict'],
            ],
        ]);
        $this->get(SiteConfigurationCache::class)->refresh();
        // Evaluated TypoScript of the site before. It lives in files that outlast a test.
        $this->get(CacheManager::class)->getCache('typoscript')->flush();
    }

    protected function site(): Site
    {
        return $this->get(SiteFinder::class)->getSiteByIdentifier('test');
    }

    protected function http(): ScriptedRequestFactory
    {
        $factory = $this->get(RequestFactory::class);
        self::assertInstanceOf(ScriptedRequestFactory::class, $factory);

        return $factory;
    }

    protected function loginAs(int $userUid): void
    {
        $user = $this->setUpBackendUser($userUid);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($user);
        Bootstrap::initializeBackendAuthentication();
    }

    /**
     * @param array<string, mixed> $fields
     */
    protected function createIssue(array $fields = [], int $user = 1): Issue
    {
        return $this->get(IssueRepository::class)->create('test', 2, [
            'title' => 'Newsletter January 2027',
            'subject' => 'News in January',
            'issue_date' => new \DateTimeImmutable('2027-01-15'),
            'send_at' => new \DateTimeImmutable('2027-01-15 09:00:00'),
            'list_ids' => [1],
            'sender_id' => 1,
            'reply_to' => 'reply@example.org',
            'consent_confirmed_by' => $user,
            'consent_confirmed_at' => new \DateTimeImmutable('2027-01-10'),
            ...$fields,
        ], $user);
    }
}
