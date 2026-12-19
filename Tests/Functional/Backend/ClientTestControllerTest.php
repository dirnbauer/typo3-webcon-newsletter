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
use Webconsulting\WebconNewsletter\Backend\Controller\ClientTestController;
use Webconsulting\WebconNewsletter\Configuration\SecretResolver;
use Webconsulting\WebconNewsletter\Tests\Functional\Handover\HandoverTestCase;

final class ClientTestControllerTest extends HandoverTestCase
{
    private const array INBOX = ['clientTest' => ['service' => 'inbox', 'inboxAddress' => 'tests@example.org', 'reportUrl' => 'https://tests.example/reports']];

    #[Test]
    public function theBuiltInChecksOfTheChosenIssueAreListed(): void
    {
        $this->createIssue(['title' => 'Older issue']);
        $issue = $this->createIssue(['title' => 'Newsletter February 2027']);

        $html = (string)$this->show(['issue' => $issue->uid])->getBody();

        self::assertStringContainsString('2. Built-in checks for “Newsletter February 2027”', $html);
        foreach (['Size', 'Links', 'Pictures', 'Contrast, light colours', 'Contrast, dark colours', 'Headings', 'Language', 'Text part'] as $check) {
            self::assertMatchesRegularExpression('#<h3[^>]*>' . $check . '</h3>\s*<span class="badge badge-(success|warning|danger)">#', $html);
        }
        self::assertStringContainsString('Older issue', $html);
        self::assertStringContainsString('Check the issue “Older issue”', $html);
    }

    #[Test]
    public function withoutAnIssueTheScreenSaysWhereOneIsMade(): void
    {
        $html = (string)$this->show()->getBody();

        self::assertStringContainsString('There is no issue yet', $html);
        self::assertStringNotContainsString('Built-in checks for', $html);
        self::assertStringNotContainsString('<button type="submit"', $html);
    }

    #[Test]
    public function inTheDryRunAnExampleReportAppearsAndNothingIsSent(): void
    {
        $issue = $this->createIssue();

        $response = $this->post(['issue' => $issue->uid]);

        self::assertSame(303, $response->getStatusCode());
        self::assertStringContainsString('report=1', $response->getHeaderLine('location'));
        self::assertStringContainsString('Dry run: nothing was sent', $this->flash());
        self::assertSame([], $this->http()->calls());
        $html = (string)$this->show(['issue' => $issue->uid, 'report' => '1'])->getBody();
        self::assertStringContainsString('Example report', $html);
        self::assertSame(3, substr_count($html, '<span class="badge badge-info">Example</span>'));
        self::assertSame(3, preg_match_all('#<img[^>]*src="[^"]*ClientTest/example-[a-z-]+\.svg[^"]*"[^>]*alt="Picture of the mail in #', $html));
        self::assertStringNotContainsString('<img', (string)$this->show(['issue' => $issue->uid])->getBody(), 'the report appears only when asked for');
    }

    #[Test]
    public function sendingUsesBrevosTestSendWithTheConfiguredAddressAndShowsTheAnswer(): void
    {
        $this->writeSite(['newsletter' => ['transport' => 'brevo', ...self::INBOX]]);
        $this->connectKey();
        $issue = $this->createIssue(['send_at' => new \DateTimeImmutable('+1 day')]);
        $html = (string)$this->show(['issue' => $issue->uid])->getBody();
        self::assertStringContainsString('testing inbox tests@example.org', $html);
        self::assertStringContainsString('href="https://tests.example/reports" target="_blank" rel="noopener noreferrer"', $html);

        $this->http()->answer(201, ['id' => 77])->answer(204);
        $response = $this->post(['issue' => $issue->uid]);

        self::assertSame(303, $response->getStatusCode());
        self::assertSame(['POST /v3/emailCampaigns', 'POST /v3/emailCampaigns/77/sendTest'], $this->http()->calls());
        self::assertSame(['emailTo' => ['tests@example.org']], $this->http()->requests[1]['body'] ?? null);
        self::assertStringContainsString('Brevo accepted the test Sent to tests@example.org.', $this->flash());

        $this->http()->answer(204)->answer(400, ['code' => 'invalid_parameter', 'data' => ['unexistingEmails' => ['tests@example.org']]]);
        $this->post(['issue' => $issue->uid]);
        self::assertStringContainsString('Brevo did not send the test Not sent to tests@example.org: Brevo does not know this address. Add it as a contact in Brevo first.', $this->flash());
    }

    #[Test]
    public function withoutAServiceTheWayIsExplainedAndNothingCanBeSent(): void
    {
        $this->writeSite(['newsletter' => ['transport' => 'brevo']]);
        $this->connectKey();
        $issue = $this->createIssue();

        $html = (string)$this->show(['issue' => $issue->uid])->getBody();
        self::assertStringContainsString('No testing service is set up for this site', $html);
        self::assertSame(4, preg_match_all('#<li>[^<]+</li>#', (string)preg_replace('#^.*<ol>(.*)</ol>.*$#s', '$1', $html)));
        self::assertStringContainsString('#f-clientTest-service', $html);
        self::assertStringNotContainsString('<button type="submit"', $html);

        $this->post(['issue' => $issue->uid]);
        self::assertStringContainsString('No testing service is set up, so nothing was sent.', $this->flash());
        self::assertSame([], $this->http()->calls());

        $this->writeSite(['newsletter' => ['transport' => 'brevo', 'clientTest' => ['service' => 'inbox', 'inboxAddress' => 'no address']]]);
        self::assertStringContainsString('The testing inbox is missing', (string)$this->show(['issue' => $issue->uid])->getBody());
    }

    #[Test]
    public function theAccountCardsShowProviderPriceAndTheDayRead(): void
    {
        $html = (string)$this->show()->getBody();

        self::assertStringContainsString('Mailgun Inspect (Email on Acid)', $html);
        self::assertStringContainsString('USD 99 a month in the plan “Basic”. Read on December 19, 2026.', $html);
        self::assertStringContainsString('No public price. Checked on December 19, 2026.', $html);
        self::assertStringContainsString('href="https://www.emailonacid.com/pricing/" target="_blank" rel="noopener noreferrer"', $html);
        self::assertStringContainsString('href="https://www.litmus.com/pricing" target="_blank" rel="noopener noreferrer"', $html);
    }

    #[Test]
    public function withoutThePermissionNothingIsShownOrSent(): void
    {
        $issue = $this->createIssue();
        $this->loginAs(2);

        self::assertSame(403, $this->show()->getStatusCode());
        self::assertSame(403, $this->post(['issue' => $issue->uid])->getStatusCode());
        self::assertSame([], $this->http()->calls());
    }

    private function connectKey(): void
    {
        putenv(SecretResolver::BREVO_ENVIRONMENT . '=' . self::KEY);
    }

    /**
     * @param array<string, int|string> $query
     */
    private function show(array $query = []): ResponseInterface
    {
        return $this->request('GET', $query);
    }

    /**
     * @param array<string, int|string> $body
     */
    private function post(array $body): ResponseInterface
    {
        return $this->request('POST', [], $body);
    }

    /**
     * @param array<string, int|string> $query
     * @param array<string, int|string> $body
     */
    private function request(string $method, array $query = [], array $body = []): ResponseInterface
    {
        $request = (new ServerRequest('https://newsletter.example/typo3/module/content/newsletter/client-tests', $method))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', new Route('/module/content/newsletter/client-tests', ['_identifier' => ClientTestController::MODULE, 'packageName' => 'webconsulting/webcon-newsletter']))
            ->withAttribute('module', $this->get(ModuleProvider::class)->getModule(ClientTestController::MODULE))
            ->withQueryParams(['site' => 'test', ...$query]);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        if ($method === 'POST') {
            $request = $request->withParsedBody([
                'token' => $this->get(FormProtectionFactory::class)->createFromRequest($request)->generateToken('webcon_newsletter', 'clienttests', 'test'),
                ...$body,
            ]);
        }
        $GLOBALS['TYPO3_REQUEST'] = $request;

        return $this->get(ClientTestController::class)->handleRequest($request);
    }

    /** The messages waiting for the next page, read once. */
    private function flash(): string
    {
        $messages = $this->get(FlashMessageService::class)->getMessageQueueByIdentifier()->getAllMessagesAndFlush();

        return implode("\n", array_map(static fn($message): string => $message->getTitle() . ' ' . $message->getMessage(), $messages));
    }
}
