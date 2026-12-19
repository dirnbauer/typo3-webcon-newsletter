<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\SignupPages;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Core\ApplicationContext;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use Webconsulting\WebconNewsletter\Command\SeedSignupPagesCommand;
use Webconsulting\WebconNewsletter\Configuration\MasterDataFactory;
use Webconsulting\WebconNewsletter\Configuration\SettingsFile;
use Webconsulting\WebconNewsletter\Domain\Enum\StatusPage;
use Webconsulting\WebconNewsletter\Signup\Page\PageBlueprint;
use Webconsulting\WebconNewsletter\Signup\Page\PageSeeder;
use Webconsulting\WebconNewsletter\Signup\Page\StatusPageResolver;
use Webconsulting\WebconNewsletter\Support\Cast;
use Webconsulting\WebconNewsletter\Tests\Functional\NewsletterTestCase;

final class SignupPagesTest extends NewsletterTestCase
{
    private const string BASE = 'https://newsletter.example';
    private const array DRY_RUN = ['newsletter' => ['transport' => 'dryrun']];

    protected array $coreExtensionsToLoad = ['extbase', 'fluid', 'frontend', 'workspaces', 'seo', 'redirects'];

    protected array $testExtensionsToLoad = [
        __DIR__ . '/../../..',
        __DIR__ . '/../Fixtures/Extensions/newsletter_fixtures',
        __DIR__ . '/Fixtures/Extensions/status_page_elements',
    ];

    protected array $siteSettings = self::DRY_RUN;

    protected array $siteSets = ['webconsulting/webcon-newsletter', 'webconsulting/newsletter-fixtures', 'webconsulting/status-page-elements'];

    #[After]
    protected function forgetKey(): void
    {
        putenv('BREVO_API_KEY');
    }

    #[Test]
    public function theSeederCreatesTheSevenPagesInBothLanguages(): void
    {
        $output = $this->seed();

        self::assertStringContainsString('Created: /newsletter, /newsletter/check-your-inbox', $output);
        foreach (StatusPage::cases() as $statusPage) {
            foreach ([0, 1] as $language) {
                $page = $this->page($statusPage->slug(), $language);
                self::assertEquals(
                    ['nav_hide' => 1, 'no_search' => 1, 'no_index' => 1, 'no_follow' => 1, 'hidden' => 0],
                    array_map(Cast::int(...), array_intersect_key($page, ['nav_hide' => 0, 'no_search' => 0, 'no_index' => 0, 'no_follow' => 0, 'hidden' => 0])),
                    $statusPage->slug() . ' ' . $language,
                );
                self::assertNotSame('', Cast::string($page['description']));
                self::assertNotSame([], $this->contentTypes($statusPage, $language));
            }
            self::assertSame($this->contentTypes($statusPage, 0), $this->contentTypes($statusPage, 1));
            self::assertSame([], array_diff($this->contentTypes($statusPage, 0), $this->get(PageBlueprint::class)->contentTypes()));
        }
        self::assertSame('Please check your inbox', $this->page(StatusPage::Pending->slug(), 0)['title']);
        self::assertSame('Bitte sehen Sie in Ihr Postfach', $this->page(StatusPage::Pending->slug(), 1)['title']);
        self::assertSame(4, Cast::int($this->page(PageSeeder::PARENT_SLUG, 1)['doktype']));
        self::assertSame(2, $this->countRows('how_to_steps_items', ['sys_language_uid' => 1]));
        self::assertSame(0, $this->countRows('sys_redirect', []), 'Creating pages must not leave redirects behind.');
    }

    #[Test]
    public function theSecondRunChangesNothingAnEditorWrote(): void
    {
        $this->seed();
        $pages = $this->countRows('pages', []);
        $elements = $this->countRows('tt_content', []);
        $uid = Cast::int($this->page(StatusPage::Error->slug(), 0)['uid']);
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['title' => 'Own title', 'no_index' => 0], ['uid' => $uid]);
        $this->getConnectionPool()->getConnectionForTable('tt_content')->update('tt_content', ['header' => 'Own words'], ['pid' => $uid]);

        self::assertStringContainsString('Nothing was created.', $this->seed());
        self::assertSame([$pages, $elements], [$this->countRows('pages', []), $this->countRows('tt_content', [])]);
        self::assertSame('Own title', $this->page(StatusPage::Error->slug(), 0)['title']);

        $this->seed(['--repair-properties' => true]);
        $page = $this->page(StatusPage::Error->slug(), 0);
        self::assertSame(['Own title', 1], [$page['title'], Cast::int($page['no_index'])]);
        self::assertGreaterThan(0, $this->countRows('tt_content', ['pid' => $uid, 'header' => 'Own words']));
    }

    #[Test]
    public function thePagesEnterTheSettingsOnlyWhereNoneIsChosen(): void
    {
        $this->get(SettingsFile::class)->write($this->site(), ['newsletter.signup.pages.error' => 3]);

        self::assertStringContainsString('newsletter.signup.pages.pending: ', $this->seed(['--print-settings' => true]));
        self::assertSame([], array_filter($this->mapping(), static fn(int $uid): bool => $uid !== 3 && $uid !== 0));

        $this->seed(['--print-settings' => false]);
        $mapping = $this->mapping();
        self::assertSame(3, $mapping['error']);
        self::assertSame(Cast::int($this->page(StatusPage::Pending->slug(), 0)['uid']), $mapping['pending']);
    }

    #[Test]
    public function productionNeedsItsOwnWord(): void
    {
        $this->inContext('Production', function (): void {
            $tester = new CommandTester($this->get(SeedSignupPagesCommand::class));

            self::assertSame(1, $tester->execute(['--site' => 'test']));
            self::assertStringContainsString('--allow-production', $tester->getDisplay());
            self::assertSame(0, $this->countRows('pages', ['slug' => PageSeeder::PARENT_SLUG]));
            self::assertSame(0, $tester->execute(['--site' => 'test', '--allow-production' => true, '--print-settings' => true]));
        });
    }

    #[Test]
    public function theAddressOfAStatusComesFromTheSettingThenTheSlugThenTheExtension(): void
    {
        $resolver = $this->get(StatusPageResolver::class);
        self::assertSame(self::BASE . '/_newsletter/status/pending', (string)$resolver->uri($this->site(), 0, StatusPage::Pending));
        self::assertSame(self::BASE . '/de/_newsletter/status/pending', (string)$resolver->uri($this->site(), 1, StatusPage::Pending));

        $this->seed();
        self::assertSame(self::BASE . '/newsletter/check-your-inbox', (string)$resolver->uri($this->site(), 0, StatusPage::Pending));
        self::assertSame(self::BASE . '/de/newsletter/check-your-inbox', (string)$resolver->uri($this->site(), 1, StatusPage::Pending));

        $this->writeSite(['newsletter' => ['transport' => 'dryrun', 'signup' => ['pages' => ['pending' => 3]]]]);
        self::assertSame(self::BASE . '/imprint', (string)$resolver->uri($this->site(), 0, StatusPage::Pending));
        self::assertSame(self::BASE . '/de/impressum', (string)$resolver->uri($this->site(), 1, StatusPage::Pending));
    }

    #[Test]
    public function searchEnginesStayAway(): void
    {
        $this->seed();

        foreach (StatusPage::cases() as $statusPage) {
            foreach (['', '/de'] as $prefix) {
                $response = $this->executeFrontendSubRequest(new InternalRequest(self::BASE . $prefix . $statusPage->slug()));
                self::assertSame(200, $response->getStatusCode());
                self::assertSame('noindex', $response->getHeaderLine('X-Robots-Tag'), $statusPage->slug());
                self::assertStringContainsString('<meta name="robots" content="noindex,nofollow">', (string)$response->getBody());
            }
        }
        $other = $this->executeFrontendSubRequest(new InternalRequest(self::BASE . '/imprint'));
        self::assertSame([200, ''], [$other->getStatusCode(), $other->getHeaderLine('X-Robots-Tag')]);

        $index = (string)$this->executeFrontendSubRequest(new InternalRequest(self::BASE . '/?type=1533906435'))->getBody();
        self::assertSame(1, preg_match('#<loc>([^<]+)</loc>#', $index, $address));
        $sitemap = (string)$this->executeFrontendSubRequest(new InternalRequest(html_entity_decode($address[1] ?? '')))->getBody();
        self::assertStringContainsString('/imprint', $sitemap);
        self::assertStringNotContainsString('/newsletter/', $sitemap);
    }

    #[Test]
    public function theDemoNoticeBelongsToTheDryRun(): void
    {
        $this->seed();
        $address = self::BASE . StatusPage::Pending->slug();
        self::assertStringContainsString('Demo: no e-mail is sent', (string)$this->executeFrontendSubRequest(new InternalRequest($address))->getBody());

        putenv('BREVO_API_KEY=not-a-key');
        $this->writeSite(['newsletter' => ['transport' => 'brevo', 'storagePid' => 2, 'signup' => ['listIds' => ['7'], 'doiTemplateId' => ['en' => 3]]]]);

        $live = (string)$this->executeFrontendSubRequest(new InternalRequest($address))->getBody();
        self::assertStringContainsString('What happens next', $live);
        self::assertStringNotContainsString('Demo: no e-mail is sent', $live);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function seed(array $options = []): string
    {
        $tester = new CommandTester($this->get(SeedSignupPagesCommand::class));
        // Without the setting the pages are found by their slug.
        self::assertSame(0, $tester->execute(['--site' => 'test', '--contact-page' => '3', '--print-settings' => true, ...$options]), $tester->getDisplay());

        return $tester->getDisplay();
    }

    /**
     * @return array<string, int>
     */
    private function mapping(): array
    {
        $signup = $this->get(MasterDataFactory::class)->forSite($this->site())->signup;
        $mapping = [];
        foreach (StatusPage::cases() as $statusPage) {
            $mapping[$statusPage->value] = $signup->page($statusPage);
        }

        return $mapping;
    }

    /**
     * @return array<string, mixed>
     */
    private function page(string $slug, int $language): array
    {
        $row = $this->getConnectionPool()->getConnectionForTable('pages')->select(['*'], 'pages', ['slug' => $slug, 'sys_language_uid' => $language])->fetchAssociative();
        self::assertIsArray($row, $slug . ' ' . $language);

        return $row;
    }

    /**
     * @return list<string>
     */
    private function contentTypes(StatusPage $statusPage, int $language): array
    {
        $page = $this->page($statusPage->slug(), 0);

        return array_map(Cast::string(...), $this->getConnectionPool()->getConnectionForTable('tt_content')
            ->select(['CType'], 'tt_content', ['pid' => $page['uid'], 'sys_language_uid' => $language, 'hidden' => 0], [], ['sorting' => 'ASC'])->fetchFirstColumn());
    }

    /**
     * @param array<string, int|string> $where
     */
    private function countRows(string $table, array $where): int
    {
        return $this->getConnectionPool()->getConnectionForTable($table)->count('uid', $table, $where);
    }

    /**
     * @param non-empty-string $context
     */
    private function inContext(string $context, \Closure $do): void
    {
        $initialize = static fn(ApplicationContext $applicationContext) => Environment::initialize(
            $applicationContext,
            Environment::isCli(),
            Environment::isComposerMode(),
            Environment::getProjectPath(),
            Environment::getPublicPath(),
            Environment::getVarPath(),
            Environment::getConfigPath(),
            Environment::getCurrentScript(),
            Environment::isWindows() ? 'WINDOWS' : 'UNIX',
        );
        $before = Environment::getContext();
        $initialize(new ApplicationContext($context));
        try {
            $do();
        } finally {
            $initialize($before);
        }
    }
}
