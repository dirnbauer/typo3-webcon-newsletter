<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Backend;

use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\FormProtection\FormProtectionFactory;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use Webconsulting\WebconNewsletter\Backend\Controller\MasterDataController;
use Webconsulting\WebconNewsletter\Configuration\MasterDataFactory;
use Webconsulting\WebconNewsletter\Configuration\SettingsFile;
use Webconsulting\WebconNewsletter\Configuration\SiteConfigurationCache;
use Webconsulting\WebconNewsletter\Contract\AccountDirectoryInterface;
use Webconsulting\WebconNewsletter\Domain\Enum\ConsentState;
use Webconsulting\WebconNewsletter\Domain\Enum\DeliveryState;
use Webconsulting\WebconNewsletter\Domain\ErrorCode;
use Webconsulting\WebconNewsletter\Signup\ConsentRepository;
use Webconsulting\WebconNewsletter\Tests\Functional\NewsletterTestCase;

final class MasterDataControllerTest extends NewsletterTestCase
{
    private const string FILE = <<<'YAML'
        other.setting: kept
        # The company, as registered.
        newsletter.company.name: 'Example GmbH (fictional)'
        # Stays as it is.
        newsletter.company.city: Wien

        YAML;

    protected function setUp(): void
    {
        $this->testExtensionsToLoad[] = __DIR__ . '/MasterDataFixtures/newsletter_masterdata';
        parent::setUp();
        file_put_contents($this->get(SettingsFile::class)->path($this->site()), self::FILE);
        $this->get(SiteConfigurationCache::class)->refresh();
    }

    #[Test]
    public function savingWritesOnlyChangedSettingsAndKeepsComments(): void
    {
        $response = $this->post(['data' => ['company.name' => 'Example GmbH (fictional)', 'company.city' => 'Wien', 'company.street' => 'Beispielgasse 1']]);

        self::assertSame(303, $response->getStatusCode());
        $file = (string)file_get_contents($this->get(SettingsFile::class)->path($this->site()));
        self::assertSame(self::FILE . "newsletter.company.street: 'Beispielgasse 1'\n", $file);
        self::assertStringContainsString('Saved. 1 setting changed.', $this->flash());
    }

    #[Test]
    public function aWrongValueSavesNothingAndIsLinkedFromTheSummary(): void
    {
        $response = $this->post(['data' => ['company.street' => 'Beispielgasse 1', 'brevo.replyTo' => 'nobody']]);
        $html = (string)$response->getBody();

        self::assertSame(422, $response->getStatusCode());
        self::assertStringEqualsFile($this->get(SettingsFile::class)->path($this->site()), self::FILE);
        self::assertMatchesRegularExpression('#role="alert"[^>]*>.*<a href="\#f-brevo-replyTo">Reply-to address</a>: This is not an e-mail address#s', $html);
        self::assertMatchesRegularExpression('#id="f-brevo-replyTo"[^>]*value="nobody"[^>]*aria-describedby="f-brevo-replyTo-help f-brevo-replyTo-error"[^>]*aria-invalid="true"#', $html);
        // What was typed elsewhere is still there.
        self::assertStringContainsString('value="Beispielgasse 1"', $html);
    }

    #[Test]
    public function theApiKeyGoesToTheVaultAndNeverComesBack(): void
    {
        $key = 'xkeysib-fixture-0000';
        $response = $this->post(['apiKey' => $key]);

        self::assertSame(303, $response->getStatusCode());
        $identifier = 'site:test:webcon_newsletter_brevo';
        self::assertSame([$identifier => $key], $this->get(MasterDataFakeVault::class)->secrets);
        $masterData = $this->get(MasterDataFactory::class)->freshForSite($this->site());
        self::assertSame($identifier, $masterData->apiKeyIdentifier);
        self::assertSame(1, $masterData->apiKeyOwner);
        $file = (string)file_get_contents($this->get(SettingsFile::class)->path($this->site()));
        self::assertStringNotContainsString($key, $file);

        $html = (string)$this->show()->getBody();
        self::assertStringNotContainsString($key, $html);
        self::assertMatchesRegularExpression('#<input[^>]*type="password"[^>]*name="apiKey" value=""#', $html);
        self::assertStringContainsString('Stored in the vault', $html);
    }

    #[Test]
    public function theCompletenessListChangesWithTheLawProfile(): void
    {
        $all = (string)$this->show()->getBody();
        self::assertStringContainsString('#f-company-mediaOwner', $all);
        self::assertStringContainsString('#f-company-representatives', $all);
        self::assertStringContainsString('§ 24 MedienG', $all);

        $this->post(['data' => ['legal.profiles' => ['ch']]]);
        $swiss = (string)$this->show()->getBody();
        self::assertStringNotContainsString('#f-company-mediaOwner', $swiss);
        self::assertStringNotContainsString('#f-company-representatives', $swiss);
        self::assertStringContainsString('#f-company-street', $swiss);
    }

    #[Test]
    public function testConnectionInTheDryRunNamesTheFictionalAccount(): void
    {
        $response = $this->post(['action' => 'test']);

        self::assertSame(303, $response->getStatusCode());
        self::assertStringContainsString('Dry run: the fictional account “Dry run (fictional account)” answered. No request went to Brevo.', $this->flash());
        self::assertSame([], $this->http()->calls());
    }

    #[Test]
    public function createListAsksForNameAndFolderAndTheListIsThenSelectable(): void
    {
        $html = (string)$this->show()->getBody();
        self::assertMatchesRegularExpression('#<input[^>]*name="listName"[^>]*form="newsletter-list"#', $html);
        self::assertMatchesRegularExpression('#<select[^>]*name="listFolder"[^>]*form="newsletter-list"#', $html);

        $this->post(['action' => 'createList', 'listName' => '', 'listFolder' => 1]);
        self::assertStringContainsString('The list was not created', $this->flash());
        self::assertCount(3, (array)$this->get(AccountDirectoryInterface::class)->lists($this->site(), true)->value);

        $response = $this->post(['action' => 'createList', 'listName' => 'Readers', 'listFolder' => 1]);
        self::assertSame(303, $response->getStatusCode());
        self::assertStringContainsString('List “Readers (dry run)” (number 4) was created.', $this->flash());
        self::assertCount(4, (array)$this->get(AccountDirectoryInterface::class)->lists($this->site())->value);
        self::assertMatchesRegularExpression('#name="data\[signup\.listIds\]\[\]" value="4"#', (string)$this->show()->getBody());
    }

    #[Test]
    public function noOtherCodeCreatesAList(): void
    {
        $callers = [];
        $root = dirname(__DIR__, 3) . '/Classes';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php' && preg_match('/->createList\(|contacts\/lists[\'"]\s*,\s*[\'"]POST/', (string)file_get_contents($file->getPathname())) === 1) {
                $callers[] = substr($file->getPathname(), strlen($root) + 1);
            }
        }
        sort($callers);

        // The button, and the transport that carries the call out.
        self::assertContains('Backend/Controller/MasterDataController.php', $callers);
        self::assertSame([], array_values(array_filter($callers, static fn(string $path): bool => $path !== 'Backend/Controller/MasterDataController.php' && !str_starts_with($path, 'Transport/'))));
    }

    #[Test]
    public function theSignupGroupListsFormsAndOpenRequests(): void
    {
        $consents = $this->get(ConsentRepository::class);
        $waiting = $consents->create(['pid' => 2, 'site_identifier' => 'test', 'email' => 'waiting@example.org', 'list_ids' => [1], 'consent_text' => 'Yes', 'requested_at' => time(), 'state' => ConsentState::Requested, 'delivery' => DeliveryState::Queued, 'attempts' => 1, 'next_attempt_at' => time() + 300, 'error_code' => ErrorCode::Timeout]);
        $consents->create(['pid' => 2, 'site_identifier' => 'test', 'email' => 'blocked@example.org', 'list_ids' => [1], 'consent_text' => 'Yes', 'requested_at' => time(), 'state' => ConsentState::Suppressed, 'error_code' => ErrorCode::Blocked]);
        $html = (string)$this->show()->getBody();

        self::assertMatchesRegularExpression('#Form: Fixture sign-up</td>\s*<td>Page 3</td>\s*<td>Demo list B \(fictional\)</td>\s*<td><span class="badge badge-success">Ready#', $html);
        self::assertMatchesRegularExpression('#Powermail: Fixture twice</td>.*?badge-danger">Configured twice#s', $html);
        self::assertMatchesRegularExpression('#waiting@example\.org</td>.*?NL-3002</span>\s*Waiting: Brevo did not answer.*?name="consent" value="' . $waiting->uid . '"#s', $html);
        self::assertMatchesRegularExpression('#blocked@example\.org</td>.*?NL-4001</span>#s', $html);
        // A suppressed request has nothing to send again.
        self::assertSame(1, substr_count($html, 'name="consent"'));

        $response = $this->post(['action' => 'sendAgain', 'consent' => $waiting->uid]);
        self::assertSame(303, $response->getStatusCode());
        self::assertStringContainsString('The request was sent again.', $this->flash());
        self::assertSame(DeliveryState::Sent, $consents->find($waiting->uid)?->delivery);
    }

    #[Test]
    public function withoutThePermissionTheModuleIsNotReachable(): void
    {
        $this->loginAs(2);
        $shown = $this->show();
        self::assertSame(403, $shown->getStatusCode());
        self::assertStringNotContainsString('<form', (string)$shown->getBody());

        $this->request('POST', ['data' => ['company.street' => 'Beispielgasse 1']]);
        self::assertStringEqualsFile($this->get(SettingsFile::class)->path($this->site()), self::FILE);
    }

    #[Test]
    public function aReadOnlySettingsFileShowsTheLinesToCopy(): void
    {
        $file = $this->get(SettingsFile::class)->path($this->site());
        chmod($file, 0444);
        chmod(dirname($file), 0555);
        try {
            if (is_writable($file)) {
                self::markTestSkipped('This user writes every file.');
            }
            $html = (string)$this->post(['apiKey' => 'xkeysib-fixture-0000', 'data' => ['company.street' => 'Beispielgasse 1']])->getBody();
        } finally {
            chmod(dirname($file), 0775);
            chmod($file, 0664);
        }

        self::assertStringEqualsFile($file, self::FILE);
        self::assertStringContainsString('newsletter.company.street: &#039;Beispielgasse 1&#039;', $html);
        self::assertStringContainsString('config/sites/test/settings.yaml', $html);
        self::assertSame([], $this->get(MasterDataFakeVault::class)->secrets);
    }

    private function show(): ResponseInterface
    {
        return $this->request('GET');
    }

    /**
     * @param array<string, mixed> $body
     */
    private function post(array $body): ResponseInterface
    {
        return $this->request('POST', $body);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function request(string $method, array $body = []): ResponseInterface
    {
        $request = (new ServerRequest('https://newsletter.example/typo3/module/content/newsletter/master-data', $method))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', new Route('/module/content/newsletter/master-data', ['_identifier' => MasterDataController::MODULE, 'packageName' => 'webconsulting/webcon-newsletter']))
            ->withAttribute('module', $this->get(ModuleProvider::class)->getModule(MasterDataController::MODULE))
            ->withQueryParams(['site' => 'test']);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        if ($method === 'POST') {
            $request = $request->withParsedBody([
                'token' => $this->get(FormProtectionFactory::class)->createFromRequest($request)->generateToken('webcon_newsletter', 'masterdata', 'test'),
                ...$body,
            ]);
        }
        $GLOBALS['TYPO3_REQUEST'] = $request;

        return $this->get(MasterDataController::class)->handleRequest($request);
    }

    /** The messages waiting for the next page, read once. */
    private function flash(): string
    {
        $messages = $this->get(FlashMessageService::class)->getMessageQueueByIdentifier()->getAllMessagesAndFlush();

        return implode("\n", array_map(static fn($message): string => $message->getTitle() . ' ' . $message->getMessage(), $messages));
    }
}
