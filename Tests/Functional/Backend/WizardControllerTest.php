<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Backend;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\ApplicationContext;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\FormProtection\FormProtectionFactory;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use Webconsulting\WebconNewsletter\Backend\Controller\IssueController;
use Webconsulting\WebconNewsletter\Backend\Controller\WizardController;
use Webconsulting\WebconNewsletter\Domain\Enum\IssueState;
use Webconsulting\WebconNewsletter\Domain\Enum\LogAction;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Repository\IssueRepository;
use Webconsulting\WebconNewsletter\Domain\Repository\ItemRepository;
use Webconsulting\WebconNewsletter\Tests\Functional\Handover\HandoverTestCase;
use Webconsulting\WebconNewsletter\Tests\Support\GmailRecorder;
use Webconsulting\WebconNewsletter\Transport\SingleTestMail;
use Webconsulting\WebconNewsletter\Transport\TransportFactory;

/** The wizard as an editor meets it: one request per button, in the dry run. */
final class WizardControllerTest extends HandoverTestCase
{
    #[Test]
    public function stepOneShowsEveryFieldWithItsDefault(): void
    {
        $html = $this->body($this->show());

        self::assertStringContainsString('Step 1 of 7: Issue', $html);
        self::assertMatchesRegularExpression('#<h1 id="nl-heading"[^>]*tabindex="-1"#', $html);
        self::assertStringContainsString('data-nl-focus="nl-heading"', $html);
        self::assertStringContainsString('class="nav-link active" aria-current="step"', $html);
        self::assertStringContainsString('class="nav-link disabled" aria-disabled="true"', $html);
        self::assertStringNotContainsString('value="goto:5"', $html);
        foreach (['title', 'occasion', 'language', 'issue_date', 'send_at', 'subject', 'preheader', 'intro'] as $name) {
            self::assertMatchesRegularExpression('#name="' . $name . '"#', $html, $name);
        }
        self::assertMatchesRegularExpression('#id="title"[^>]*value="Newsletter [A-Z][a-z]+ \d{4}"#s', $html, 'the name is suggested');
        self::assertMatchesRegularExpression('#id="issue_date"[^>]*value="' . date('Y-m-d') . '"#s', $html, 'today is the date of the issue');
        self::assertStringContainsString('Dry run', $html);
    }

    #[Test]
    public function anEmptyNameIsListedWithALinkToTheFieldAndNothingIsCreated(): void
    {
        $response = $this->post(['action' => 'next', 'title' => '', 'issue_date' => '2027-01-15', 'language' => '0']);
        $html = $this->body($response);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('data-nl-focus="nl-errors"', $html);
        self::assertMatchesRegularExpression('#id="nl-errors" role="alert"#', $html);
        self::assertStringContainsString('<a href="#title" data-nl-error-link>The issue needs a name.</a>', $html);
        self::assertMatchesRegularExpression('#id="title"[^>]*aria-describedby="[^"]*title-error"[^>]*aria-invalid="true"#s', $html);
        self::assertSame([], $this->get(IssueRepository::class)->findBySite('test'));
    }

    #[Test]
    public function aTimeOfSendingInThePastIsRefused(): void
    {
        $html = $this->body($this->post(['action' => 'next', 'title' => 'Late', 'issue_date' => '2027-01-15', 'language' => '0', 'send_at' => date('Y-m-d\TH:i', time() + 300)]));

        self::assertStringContainsString('The time of sending must be at least 15 minutes from now', $html);
    }

    #[Test]
    public function aValidStepOneCreatesTheIssueAndLeadsToStepTwo(): void
    {
        $response = $this->post(['action' => 'next', 'title' => 'Letter in March', 'occasion' => 'Spring fair', 'issue_date' => '2027-03-01', 'language' => '0']);

        self::assertSame(303, $response->getStatusCode());
        self::assertStringContainsString('step=2', $response->getHeaderLine('location'));
        $issue = $this->get(IssueRepository::class)->findBySite('test')[0];
        self::assertSame('Letter in March', $issue->title);
        self::assertSame('Letter in March: Spring fair', $issue->subject, 'the subject defaults to name and occasion');
        self::assertSame(IssueState::Draft, $issue->state);

        $html = $this->body($this->post(['action' => 'next', 'title' => 'Letter in March', 'issue_date' => '2027-03-01', 'language' => '0']));
        self::assertStringContainsString('Another issue of this site already has this name.', $html);
    }

    #[Test]
    public function aLaterStepStaysClosedUntilTheStepsBeforeAreComplete(): void
    {
        $issue = $this->draft();

        $response = $this->show(['issue' => $issue->uid, 'step' => 5]);

        self::assertSame(303, $response->getStatusCode());
        self::assertStringContainsString('step=2', $response->getHeaderLine('location'));
        self::assertStringContainsString('Step 5 opens when the steps before it are complete.', $this->flash());
    }

    #[Test]
    public function stepTwoWithoutASelectionSaysWhatToAdd(): void
    {
        $issue = $this->draft();

        $html = $this->body($this->post(['action' => 'next'], ['issue' => $issue->uid, 'step' => 2]));

        self::assertStringContainsString('Nothing is selected yet. Add a page, a page with subpages, news or a prepared selection.', $html);
        self::assertStringContainsString('Add a page with subpages', $html);
    }

    #[Test]
    public function collectingListsTheItemsAndAnEmptyTextStopsStepThree(): void
    {
        $issue = $this->draft();

        $this->post(['action' => 'collect', 'pages' => ['3', '4']], ['issue' => $issue->uid, 'step' => 2]);
        $html = $this->body($this->show(['issue' => $issue->uid, 'step' => 2]));
        self::assertStringContainsString('2 items are included, out of 2.', $html);
        self::assertSame(2, preg_match_all('#name="include\[\]" value="pages:\d+"[^>]*checked="checked"#', $html));

        // The form says which selection its list belongs to; with another selection the ticks would not count.
        self::assertSame(1, preg_match('#name="hash" value="([^"]+)"#', $html, $hash));
        $response = $this->post(['action' => 'next', 'hash' => $hash[1] ?? '', 'pages' => ['3', '4'], 'listed' => ['pages:3', 'pages:4'], 'include' => ['pages:3']], ['issue' => $issue->uid, 'step' => 2]);
        self::assertSame(303, $response->getStatusCode(), $this->body($response));
        $items = array_values(array_filter($this->get(ItemRepository::class)->findByIssue($issue->uid), static fn($item): bool => !$item->excluded));
        self::assertCount(1, $items, 'the unticked page is left out');

        // The fixture pages have no abstract: the text is missing, and the editor is told which item.
        $html = $this->body($this->post(['action' => 'next', 'items' => [$items[0]->uid => ['title' => 'Imprint', 'text' => '']]], ['issue' => $issue->uid, 'step' => 3]));
        self::assertStringContainsString('Item 1, “Imprint”, needs a text.', $html);
        self::assertStringContainsString('href="#item-' . $items[0]->uid . '-text"', $html);
    }

    #[Test]
    public function stepFourNeedsRecipientsAndTheStatementOnConsent(): void
    {
        $issue = $this->ready(['list_ids' => [], 'consent_confirmed_by' => 0, 'consent_confirmed_at' => 0]);

        $html = $this->body($this->post(['action' => 'next', 'sent' => '1', 'sender' => '1', 'reply_to' => 'nobody'], ['issue' => $issue->uid, 'step' => 4]));

        self::assertStringContainsString('Choose at least one list or one segment.', $html);
        self::assertStringContainsString('This is not an e-mail address. Enter one like name@example.org.', $html);
        self::assertStringContainsString('Confirm the statement on consent.', $html);
        self::assertStringContainsString('lists, segments and the sender are fictional', $html);

        $response = $this->post(['action' => 'next', 'sent' => '1', 'lists' => ['1'], 'sender' => '1', 'reply_to' => 'reply@example.org', 'consent' => '1'], ['issue' => $issue->uid, 'step' => 4]);
        self::assertSame(303, $response->getStatusCode(), $this->body($response));
        self::assertContains(LogAction::ConsentConfirmed, $this->timeline($issue));
        self::assertNotNull($this->read($issue)->consentConfirmedAt);
    }

    #[Test]
    public function thePreviewMarksTheCurrentStepTabAndWidthAndKeepsStepChangesAsSubmits(): void
    {
        $issue = $this->ready();
        $html = $this->body($this->show(['issue' => $issue->uid, 'step' => 5, 'width' => '360']));

        self::assertStringContainsString('<button type="submit" class="nav-link" name="action" value="goto:3"', $html);
        self::assertStringNotContainsString('value="goto:5"', $html);
        self::assertMatchesRegularExpression('#class="nav-link active" href="[^"]*tab=html[^"]*" aria-current="page"#', $html);
        self::assertMatchesRegularExpression('#class="btn btn-default active" href="[^"]*width=360[^"]*" aria-current="true"#', $html);
    }

    #[Test]
    public function changingThePreviewKeepsTheDeviceAndDoesNotSaveUntilApply(): void
    {
        $issue = $this->ready(['preset' => 'lagoon']);
        $query = ['issue' => $issue->uid, 'step' => 5, 'width' => '360', 'scheme' => 'dark', 'preset' => 'gold'];
        $html = $this->body($this->show($query));
        self::assertStringContainsString('nl-frame--360 nl-frame--dark', $html);
        self::assertStringContainsString('preset=gold', $html);
        self::assertSame('lagoon', $this->read($issue)->preset);
        $response = $this->post(['action' => 'apply', 'preset' => 'gold'], $query);
        self::assertStringContainsString('width=360', $response->getHeaderLine('Location'));
        self::assertStringContainsString('scheme=dark', $response->getHeaderLine('Location'));
        self::assertSame('gold', $this->read($issue)->preset);
    }

    #[Test]
    public function privatePictureAndDescriptionNeedReviewInThePreview(): void
    {
        $issue = $this->ready();
        $query = ['issue' => $issue->uid, 'step' => 5];
        $items = $this->get(ItemRepository::class);
        $item = $items->findByIssue($issue->uid)[0];
        $cache = $this->get(CacheManager::class)->getCache('webcon_newsletter');
        $key = 'picture_1_' . $issue->uid . '_' . $item->uid;
        $cache->set($key, 'photo');
        $cache->set($key . '_alt_' . hash('sha256', 'photo'), 'A red boat');
        $html = $this->body($this->show($query));
        self::assertStringContainsString('Automatically generated by AI', $html);
        self::assertStringContainsString('value="A red boat"', $html);
        self::assertStringContainsString('value="usePicture:' . $item->uid . '"', $html);
        self::assertSame(0, $items->find($item->uid)?->picture());
        $this->post(['action' => 'discardPicture:' . $item->uid, 'preset' => 'lagoon',
            'items' => [$item->uid => ['picture_token' => hash('sha256', 'photo')]]], $query);
        self::assertFalse($cache->has($key));
        self::assertSame('', $items->find($item->uid)->aiImageAlt);
    }

    #[Test]
    #[TestWith(['Gmail'])]
    #[TestWith(['Brevo'])]
    public function proofOnlySendsToTheConfiguredAccountAndNeverCompletesTheRegularTest(string $provider): void
    {
        $issue = $this->ready();
        $query = ['issue' => $issue->uid, 'step' => 6];
        $action = ['action' => 'sendProof', 'confirmProof' => 'self@example.org', 'addresses' => 'other@example.org'];
        $recorder = $this->get(GmailRecorder::class);
        self::assertSame($recorder, $this->get(SingleTestMail::class));
        $file = tempnam(Environment::getVarPath(), 'gmail');
        self::assertIsString($file);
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
        $brevo = $provider === 'Brevo';
        $prefix = $brevo ? 'WEBCON_NEWSLETTER_PROOF_' : 'WEBCON_NEWSLETTER_GMAIL_';
        $variables = [
            $prefix . 'SITE' => 'test',
            $prefix . 'USER' => 'self@example.org',
            $prefix . 'ORIGIN' => 'https://public.example',
            $prefix . ($brevo ? 'KEY_FILE' : 'PASSWORD_FILE') => $file,
        ];
        try {
            foreach ($variables as $name => $value) {
                putenv($name . '=' . $value);
            }
            self::assertStringNotContainsString('sendProof', $this->body($this->show($query)));
            $initialize(new ApplicationContext('Development'));
            $html = $this->body($this->show($query));
            self::assertMatchesRegularExpression('#value="sendProof"[^>]+disabled#', $html);
            self::assertStringNotContainsString('name="confirmProof"', $html);
            $this->post($action, $query);
            self::assertStringContainsString('Could not confirm', $this->flash());
            file_put_contents($file, $brevo ? self::KEY : 'abcd efgh ijkl mnop');
            putenv(TransportFactory::LOCK . '=1');
            $this->post($action, $query);
            self::assertNull($recorder->mail);
            putenv(TransportFactory::LOCK);
            $this->letEditorsEdit();
            $this->loginAs(2);
            self::assertStringNotContainsString('self@example.org', $this->body($this->show($query)));
            $this->post($action, $query);
            self::assertNull($recorder->mail);
            $this->loginAs(1);
            self::assertTrue($recorder->ready());
            self::assertSame('self@example.org', $recorder->address($issue));
            $this->flash();
            $html = $this->body($this->show($query));
            self::assertStringContainsString('via ' . $provider . ' to self@example.org', $html);
            self::assertDoesNotMatchRegularExpression('#value="sendProof"[^>]+disabled#', $html);
            $this->post(['action' => 'sendProof', 'confirmProof' => 'other@example.org'], $query);
            self::assertStringContainsString('Please confirm delivery', $this->flash());
            self::assertNull($recorder->mail);
            $http = $this->http()->answer(201, ['messageId' => 'test-id']);
            $this->post($action, $query);
            self::assertStringContainsString($provider . ' accepted', $this->flash());
            if ($brevo) {
                self::assertNull($recorder->mail);
                self::assertSame(['POST /v3/smtp/email'], $http->calls());
                $request = $http->requests[0];
                self::assertNotNull($request);
                $body = $request['body'];
                self::assertIsArray($body);
                self::assertSame([['email' => 'self@example.org']], $body['to']);
                self::assertSame(['email' => 'self@example.org'], $body['sender']);
                self::assertSame(['sender', 'to', 'subject', 'htmlContent', 'textContent'], array_keys($body));
            } else {
                self::assertSame([], $http->calls());
                self::assertNotNull($recorder->mail);
                self::assertNotNull($recorder->envelope);
                self::assertCount(1, $recorder->envelope->getRecipients());
                self::assertSame('self@example.org', $recorder->envelope->getRecipients()[0]->getAddress());
                self::assertSame('self@example.org', $recorder->mail->getTo()[0]->getAddress());
                self::assertStringNotContainsString('other@example.org', $recorder->mail->toString());
            }
            self::assertFalse($this->read($issue)->isTested());
            $this->post($action, $query);
            self::assertStringContainsString('wait one minute', $this->flash());
        } finally {
            unlink($file);
            $initialize($before);
            foreach (array_keys($variables) as $name) {
                putenv($name);
            }
            putenv(TransportFactory::LOCK);
        }
    }

    #[Test]
    public function withoutThePermissionTheApproveButtonIsOffAndSaysWhy(): void
    {
        $issue = $this->ready();
        $this->letEditorsEdit();
        $this->loginAs(2);

        $html = $this->body($this->show(['issue' => $issue->uid, 'step' => 7]));

        self::assertMatchesRegularExpression('#<button type="button"[^>]*aria-disabled="true" aria-describedby="approve-reason"[^>]*>.*?Approve this issue#s', $html);
        self::assertStringContainsString('You do not have the permission to approve issues.', $html);
        self::assertStringNotContainsString('value="approve"', $html);

        $this->post(['action' => 'approve'], ['issue' => $issue->uid, 'step' => 7]);
        self::assertSame(IssueState::Draft, $this->read($issue)->state, 'a forged request approves nothing');
    }

    #[Test]
    public function theLastStepNamesTheThemeOfTheSiteWhenTheIssueHasNone(): void
    {
        $issue = $this->ready(['preset' => '']);

        $html = $this->body($this->show(['issue' => $issue->uid, 'step' => 7]));

        self::assertStringNotContainsString('step5.preset.', $html);
        self::assertStringContainsString('Default neutral', $html);
    }

    #[Test]
    public function aChangedItemWithdrawsTheApprovalAndTheTimelineSaysSo(): void
    {
        $issue = $this->ready();
        $this->post(['action' => 'approve'], ['issue' => $issue->uid, 'step' => 7]);
        self::assertSame(IssueState::Approved, $this->read($issue)->state, $this->flash());
        $item = $this->get(ItemRepository::class)->findByIssue($issue->uid)[0];

        $this->post(['action' => 'save', 'items' => [$item->uid => ['title' => 'Imprint, renewed', 'text' => 'Who is behind this site.']]], ['issue' => $issue->uid, 'step' => 3]);

        self::assertSame(IssueState::Draft, $this->read($issue)->state);
        self::assertContains(LogAction::ApprovalWithdrawn, $this->timeline($issue));
        self::assertStringContainsString('its approval was withdrawn', $this->flash());
    }

    #[Test]
    public function inTheDryRunTheLastStepSchedulesTheIssueAndNothingLeaves(): void
    {
        $issue = $this->ready();
        $this->post(['action' => 'approve'], ['issue' => $issue->uid, 'step' => 7]);

        $response = $this->post(['action' => 'schedule', 'send_at' => date('Y-m-d\TH:i', time() + 86400)], ['issue' => $issue->uid, 'step' => 7]);

        self::assertSame(303, $response->getStatusCode());
        self::assertStringContainsString('/detail', $response->getHeaderLine('location'));
        self::assertSame(IssueState::Scheduled, $this->read($issue)->state);
        self::assertSame([], $this->http()->calls());
        self::assertStringContainsString('Dry run: the issue is scheduled', $this->flash());
    }

    #[Test]
    public function whenBrevoDoesNotAnswerStepFourSaysSoAndOffersToTryAgain(): void
    {
        $issue = $this->ready();
        $this->connectBrevo();

        // Lists, segments and senders: Brevo answers each with "service unavailable".
        $this->http()->answer(503, ['code' => 'unavailable'])->answer(503, ['code' => 'unavailable'])->answer(503, ['code' => 'unavailable']);
        $html = $this->body($this->show(['issue' => $issue->uid, 'step' => 4]));

        self::assertStringContainsString('Brevo could not be asked just now', $html);
        self::assertStringContainsString('Reload from Brevo', $html);
        self::assertStringNotContainsString('fictional', $html);
    }

    #[Test]
    public function aWorkspaceAndMissingRightsAreExplained(): void
    {
        $this->letEditorsEdit(false);
        $this->loginAs(2);
        self::assertStringContainsString('You may not edit issues of this site', $this->body($this->show()));

        $this->loginAs(1);
        $GLOBALS['BE_USER']->workspace = 1;
        self::assertStringContainsString('Issues are edited in the live workspace', $this->body($this->show()));
    }

    #[Test]
    public function aFormThatWasOpenTooLongStoresNothing(): void
    {
        $response = $this->post(['action' => 'next', 'title' => 'Stale', '__token' => 'old']);

        self::assertSame(303, $response->getStatusCode());
        self::assertStringContainsString('The page was open for too long', $this->flash());
        self::assertSame([], $this->get(IssueRepository::class)->findBySite('test'));
    }

    private function draft(): Issue
    {
        return $this->createIssue(['send_at' => new \DateTimeImmutable('+1 day'), 'list_ids' => [], 'consent_confirmed_by' => 0, 'consent_confirmed_at' => 0]);
    }

    /**
     * An issue with one item that has passed steps 1 to 4.
     *
     * @param array<string, mixed> $fields
     */
    private function ready(array $fields = []): Issue
    {
        $issue = $this->createIssue(['send_at' => new \DateTimeImmutable('+1 day'), ...$fields]);
        $this->post(['action' => 'save', 'pages' => ['3'], 'listed' => ['pages:3'], 'include' => ['pages:3']], ['issue' => $issue->uid, 'step' => 2]);
        $item = $this->get(ItemRepository::class)->findByIssue($issue->uid)[0];
        $this->post(['action' => 'save', 'items' => [$item->uid => ['title' => 'Imprint', 'text' => 'Who is behind this site.']]], ['issue' => $issue->uid, 'step' => 3]);
        $this->flash();

        return $this->read($issue);
    }

    /** The group of user 2 may write issues and reach the pages, but holds none of the newsletter options. */
    private function letEditorsEdit(bool $issues = true): void
    {
        $this->getConnectionPool()->getConnectionForTable('be_groups')->update('be_groups', [
            'tables_select' => 'pages,tx_webconnewsletter_issue,tx_webconnewsletter_item,tx_webconnewsletter_log',
            'tables_modify' => $issues ? 'tx_webconnewsletter_issue,tx_webconnewsletter_item,tx_webconnewsletter_log' : '',
            'db_mountpoints' => '1',
            'workspace_perms' => 1,
        ], ['uid' => 1]);
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['perms_everybody' => 31], ['sys_language_uid' => 0]);
    }

    /**
     * @param array<string, int|string> $query
     */
    private function show(array $query = []): ResponseInterface
    {
        return $this->request('GET', $query);
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, int|string> $query
     */
    private function post(array $body, array $query = []): ResponseInterface
    {
        return $this->request('POST', $query, $body);
    }

    /**
     * @param array<string, int|string> $query
     * @param array<string, mixed> $body
     */
    private function request(string $method, array $query = [], array $body = []): ResponseInterface
    {
        $path = '/module/content/newsletter/issues/wizard';
        $request = (new ServerRequest('https://newsletter.example/typo3' . $path, $method))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', new Route($path, ['_identifier' => IssueController::MODULE . '.wizard', 'packageName' => 'webconsulting/webcon-newsletter']))
            ->withAttribute('module', $this->get(ModuleProvider::class)->getModule(IssueController::MODULE))
            ->withQueryParams(['site' => 'test', ...$query]);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        if ($method === 'POST') {
            $request = $request->withParsedBody([
                '__token' => $this->get(FormProtectionFactory::class)->createFromRequest($request)->generateToken('webcon_newsletter', 'wizard', (string)($query['issue'] ?? 0)),
                ...$body,
            ]);
        }
        $GLOBALS['TYPO3_REQUEST'] = $request;

        return $this->get(WizardController::class)->handleRequest($request);
    }

    private function body(ResponseInterface $response): string
    {
        return html_entity_decode((string)$response->getBody(), ENT_QUOTES | ENT_HTML5);
    }

    /** The messages waiting for the next page, read once. */
    private function flash(): string
    {
        $messages = $this->get(FlashMessageService::class)->getMessageQueueByIdentifier()->getAllMessagesAndFlush();

        return implode("\n", array_map(static fn($message): string => $message->getTitle() . ' ' . $message->getMessage(), $messages));
    }
}
