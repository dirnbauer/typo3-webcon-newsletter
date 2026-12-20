<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Backend;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\FormProtection\FormProtectionFactory;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use Webconsulting\WebconNewsletter\Backend\Controller\IssueController;
use Webconsulting\WebconNewsletter\Domain\Enum\IssueState;
use Webconsulting\WebconNewsletter\Domain\Repository\IssueRepository;
use Webconsulting\WebconNewsletter\Tests\Functional\Handover\HandoverTestCase;

/** The list of issues, the detail screen and the preview of the mail. */
final class IssueControllerTest extends HandoverTestCase
{
    #[Test]
    public function withoutIssuesTheListSaysWhatAnIssueIsAndOffersANewOne(): void
    {
        $html = $this->body($this->call('list'));

        self::assertStringContainsString('No issues yet', $html);
        self::assertStringContainsString('New issue', $html);
        self::assertStringContainsString('Dry run: nothing leaves this installation.', $html);
        self::assertStringNotContainsString('<table', $html);
    }

    #[Test]
    public function theListNamesStateAndActionsOfEachIssue(): void
    {
        $draft = $this->createIssue(['title' => 'Draft letter']);
        $scheduled = $this->service()->schedule($this->service()->handOver($this->approvedIssue(), 1), 1);

        $html = $this->body($this->call('list'));

        self::assertStringContainsString('2 issues of 2', $html);
        self::assertStringContainsString('aria-label="Continue “Draft letter”"', $html);
        self::assertStringContainsString('value="delete:' . $draft->uid . '"', $html);
        self::assertStringContainsString('value="cancel:' . $scheduled->uid . '"', $html);
        self::assertStringNotContainsString('value="delete:' . $scheduled->uid . '"', $html, 'only a draft can be deleted');

        self::assertStringContainsString('One issue of 2', $this->body($this->call('list', ['state' => 'draft'])));
    }

    #[Test]
    public function aDraftIsDeletedAndAScheduleCancelledOnlyWithAValidToken(): void
    {
        $draft = $this->createIssue(['title' => 'Draft letter']);
        $scheduled = $this->service()->schedule($this->service()->handOver($this->approvedIssue(), 1), 1);

        $this->call('list', [], ['action' => 'delete:' . $draft->uid, '__token' => 'forged']);
        self::assertNotNull($this->get(IssueRepository::class)->find($draft->uid));

        self::assertSame(303, $this->call('list', [], ['action' => 'delete:' . $draft->uid])->getStatusCode());
        self::assertNull($this->get(IssueRepository::class)->find($draft->uid));

        $this->call('list', [], ['action' => 'cancel:' . $scheduled->uid]);
        self::assertSame(IssueState::HandedOver, $this->read($scheduled)->state);
    }

    #[Test]
    public function theDetailShowsWhatHappenedAndThePreviewIsLockedDown(): void
    {
        $issue = $this->approvedIssue();

        $html = $this->body($this->call('detail', ['issue' => $issue->uid]));
        self::assertStringContainsString('What happened', $html);
        self::assertStringContainsString('The mail as it was approved', $html);

        $preview = $this->call('preview', ['issue' => $issue->uid]);
        self::assertSame("default-src 'none'; style-src 'unsafe-inline'; img-src https: http: data:", $preview->getHeaderLine('Content-Security-Policy'));
        self::assertStringContainsString('News in January', (string)$preview->getBody(), 'the stored mail, not a new one');
    }

    /** The switch of step 5 decides, not the colour scheme of the editor's own screen. */
    #[Test]
    #[TestWith(['light', '@media not all{'])]
    #[TestWith(['dark', '@media all{'])]
    public function theSwitchDecidesTheColourSchemeOfThePreview(string $scheme, string $expected): void
    {
        $issue = $this->approvedIssue();
        $this->getConnectionPool()->getConnectionForTable('tx_webconnewsletter_issue')->update(
            'tx_webconnewsletter_issue',
            ['html_snapshot' => '<html><head><style>@media (prefers-color-scheme:dark){.em-bg{color:#fff}}</style></head><body></body></html>'],
            ['uid' => $issue->uid],
        );

        $html = (string)$this->call('preview', ['issue' => $issue->uid, 'scheme' => $scheme])->getBody();
        self::assertStringContainsString($expected, $html);
        self::assertStringNotContainsString('prefers-color-scheme', $html);
    }

    /**
     * @param array<string, int|string> $query
     * @param array<string, int|string> $body
     */
    private function call(string $action, array $query = [], array $body = []): ResponseInterface
    {
        $path = '/module/content/newsletter/issues' . ($action === 'list' ? '' : '/' . $action);
        $request = (new ServerRequest('https://newsletter.example/typo3' . $path, $body === [] ? 'GET' : 'POST'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', new Route($path, ['_identifier' => IssueController::MODULE . ($action === 'list' ? '' : '.' . $action), 'packageName' => 'webconsulting/webcon-newsletter']))
            ->withAttribute('module', $this->get(ModuleProvider::class)->getModule(IssueController::MODULE))
            ->withQueryParams(['site' => 'test', ...$query]);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        if ($body !== []) {
            $request = $request->withParsedBody([
                '__token' => $this->get(FormProtectionFactory::class)->createFromRequest($request)->generateToken('webcon_newsletter', 'issues'),
                ...$body,
            ]);
        }
        $GLOBALS['TYPO3_REQUEST'] = $request;

        return $this->get(IssueController::class)->{$action . 'Action'}($request);
    }

    private function body(ResponseInterface $response): string
    {
        return html_entity_decode((string)$response->getBody(), ENT_QUOTES | ENT_HTML5);
    }
}
