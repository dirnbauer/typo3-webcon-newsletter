<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit\Transport;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Cache\Backend\TransientMemoryBackend;
use TYPO3\CMS\Core\Cache\Frontend\VariableFrontend;
use Webconsulting\WebconNewsletter\Configuration\Secret;
use Webconsulting\WebconNewsletter\Domain\Dto\CampaignPayload;
use Webconsulting\WebconNewsletter\Domain\Dto\CampaignReference;
use Webconsulting\WebconNewsletter\Domain\Dto\DoubleOptInRequest;
use Webconsulting\WebconNewsletter\Domain\Enum\CampaignState;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportErrorKind;
use Webconsulting\WebconNewsletter\Domain\Exception\TransportException;
use Webconsulting\WebconNewsletter\Tests\Support\ScriptedRequestFactory;
use Webconsulting\WebconNewsletter\Transport\Brevo\BrevoClient;
use Webconsulting\WebconNewsletter\Transport\Brevo\BrevoTransport;
use Webconsulting\WebconNewsletter\Transport\Brevo\RateLimit;

/** Answers in the form Brevo's API reference gives them. No request leaves the test. */
final class BrevoTransportTest extends TestCase
{
    private const string KEY = 'xkeysib-not-a-real-key';

    private ScriptedRequestFactory $http;
    private RateLimit $rateLimit;
    private BrevoTransport $brevo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->http = new ScriptedRequestFactory();
        $this->rateLimit = new RateLimit(new VariableFrontend('test', new TransientMemoryBackend()), 'test');
        $this->brevo = new BrevoTransport(new BrevoClient($this->http, new Secret(self::KEY), $this->rateLimit));
    }

    #[Test]
    public function theKeyIsInTheHeaderAndRedirectsAreNotFollowed(): void
    {
        $this->http->answer(200, ['email' => 'a@example.org', 'companyName' => 'Example GmbH', 'plan' => [['type' => 'sms', 'credits' => 5], ['type' => 'subscription', 'credits' => 4000]]]);

        $account = $this->brevo->account();

        self::assertSame(['Example GmbH', 'a@example.org', 'subscription', 4000, false], array_values(get_object_vars($account)));
        self::assertSame(['GET /v3/account'], $this->http->calls());
        $options = $this->http->requests[0]['options'] ?? [];
        self::assertSame(['api-key' => self::KEY, 'accept' => 'application/json'], $options['headers']);
        self::assertFalse($options['allow_redirects']);
    }

    #[Test]
    public function sendersDomainsAndSegments(): void
    {
        $this->http->answer(200, ['senders' => [['id' => 3, 'name' => 'News', 'email' => 'news@Example.org', 'active' => true]]])
            ->answer(200, ['domains' => [['id' => 1, 'domain_name' => 'example.org', 'authenticated' => true, 'verified' => false]]])
            ->answer(200, ['segments' => [['id' => 9, 'segmentName' => 'Active', 'categoryName' => 'All']], 'count' => 1])
            ->answer(200, ['id' => 9, 'contactCount' => 12, 'countStatus' => 'computed'])
            ->answer(200, ['id' => 9, 'contactCount' => 0, 'countStatus' => 'inProgress']);

        self::assertSame('example.org', $this->brevo->senders()[0]->domain());
        $domain = $this->brevo->domains()[0];
        self::assertTrue($domain->authenticated);
        self::assertFalse($domain->verified);
        self::assertSame('Active', $this->brevo->segments()[0]->name);
        self::assertSame(12, $this->brevo->segmentCount(9)->contacts);
        self::assertNull($this->brevo->segmentCount(9)->contacts, 'still counting is not zero');
        self::assertSame(['GET /v3/senders', 'GET /v3/senders/domains', 'GET /v3/segments', 'GET /v3/segments/9', 'GET /v3/segments/9'], $this->http->calls());
    }

    #[Test]
    public function listsAreReadPageByPage(): void
    {
        $row = static fn(int $id): array => ['id' => $id, 'name' => 'List ' . $id, 'folderId' => 2, 'uniqueSubscribers' => $id * 10, 'totalSubscribers' => 0];
        $this->http->answer(200, ['lists' => array_map($row, range(1, 50)), 'count' => 51])->answer(200, ['lists' => [$row(51)], 'count' => 51]);

        $lists = $this->brevo->lists();

        self::assertCount(51, $lists);
        self::assertSame(510, $lists[50]->contacts);
        self::assertSame(['limit' => '50', 'offset' => '50'], $this->http->requests[1]['query'] ?? null);
    }

    #[Test]
    public function aCampaignIsCreatedUpdatedScheduledAndCancelled(): void
    {
        $this->http->answer(201, ['id' => 77])->answer(204)->answer(204)->answer(204);

        $reference = $this->brevo->createCampaign(self::payload());
        $this->brevo->updateCampaign($reference, self::payload('0123456789abcdef01234567'));
        $this->brevo->schedule($reference, new \DateTimeImmutable('2027-01-15 09:00', new \DateTimeZone('Europe/Vienna')));
        $this->brevo->cancelSchedule($reference);

        $recipients = ['listIds' => [4], 'exclusionListIds' => [6]];
        $campaign = [
            'name' => 'January', 'sender' => ['id' => 3], 'subject' => 'News', 'htmlContent' => '<p>Hi</p>', 'previewText' => 'Preview',
            'replyTo' => 'reply@example.org', 'recipients' => $recipients, 'tag' => 'uuid', 'mirrorActive' => true,
        ];
        self::assertSame(77, $reference->id);
        self::assertSame(['POST /v3/emailCampaigns', 'PUT /v3/emailCampaigns/77', 'PUT /v3/emailCampaigns/77', 'PUT /v3/emailCampaigns/77/status'], $this->http->calls());
        self::assertSame($campaign, $this->http->requests[0]['body'] ?? null);
        self::assertSame([...$campaign, 'updateFormId' => '0123456789abcdef01234567'], $this->http->requests[1]['body'] ?? null);
        self::assertSame(['scheduledAt' => '2027-01-15T08:00:00.000Z', 'recipients' => $recipients], $this->http->requests[2]['body'] ?? null);
        self::assertSame(['status' => 'suspended'], $this->http->requests[3]['body'] ?? null);
    }

    #[Test]
    public function aPlanWithoutTagsKeepsTheRecoveryIdInTheDraftNameAndPreservesRecipients(): void
    {
        $refusal = ['code' => 'method_not_allowed', 'message' => 'You are not allowed to avail tag option for your campaign'];
        $this->http->answer(405, $refusal)->answer(201, ['id' => 77])
            ->answer(405, $refusal)->answer(204)
            ->answer(200, ['campaigns' => [
                ['id' => 75, 'name' => 'January [TYPO3 uuid] copy'],
                ['id' => 76, 'name' => 'January [TYPO3 uuid]', 'tag' => 'other'],
                ['id' => 77, 'name' => 'January [TYPO3 uuid]', 'tag' => ''],
            ]]);

        $ref = $this->brevo->createCampaign(self::payload());
        $this->brevo->updateCampaign($ref, self::payload());

        foreach ([0, 2] as $index) {
            $expected = $this->http->requests[$index]['body'] ?? null;
            self::assertIsArray($expected);
            self::assertSame('uuid', $expected['tag']);
            unset($expected['tag']);
            $expected['name'] = 'January [TYPO3 uuid]';
            self::assertSame($expected, $this->http->requests[$index + 1]['body'] ?? null);
        }
        self::assertSame(77, $this->brevo->findByTag('uuid')?->id);
    }

    #[Test]
    public function otherCampaignFailuresNeverTriggerAnUntaggedRetry(): void
    {
        foreach ([400, 405, 500] as $status) {
            $this->http->answer($status, ['code' => 'method_not_allowed', 'message' => 'Campaign refused']);
            try {
                $this->brevo->createCampaign(self::payload());
                self::fail('Expected campaign creation to fail.');
            } catch (TransportException $error) {
                self::assertSame($status, $error->status);
            }
        }
        self::assertCount(3, $this->http->requests);
    }

    #[Test]
    public function aTestMailNamesTheAddressesBrevoRefuses(): void
    {
        $this->http->answer(204)
            ->answer(400, ['code' => 'invalid_parameter', 'message' => 'Test email could not be sent', 'data' => ['unexistingEmails' => ['u@example.org'], 'withoutListEmails' => ['w@example.org'], 'blackListedEmails' => ['b@example.org']]])
            ->answer(400, ['code' => 'invalid_parameter', 'message' => 'Daily limit reached']);
        $campaign = new CampaignReference(77);

        self::assertSame(['a@example.org'], $this->brevo->sendTest($campaign, ['a@example.org'])->sent);
        $result = $this->brevo->sendTest($campaign, ['u@example.org', 'w@example.org', 'b@example.org']);
        self::assertSame([[], ['b@example.org'], ['u@example.org'], ['w@example.org']], [$result->sent, $result->blocked, $result->unknown, $result->withoutList]);
        self::assertSame(['emailTo' => ['a@example.org']], $this->http->requests[0]['body'] ?? null);
        $this->expectExceptionObject(new TransportException(TransportErrorKind::InvalidRequest, 'sendTest', 400, 'invalid_parameter'));
        $this->brevo->sendTest($campaign, ['a@example.org']);
    }

    #[Test]
    public function stateAndStatistics(): void
    {
        $this->http->answer(200, ['id' => 77, 'status' => 'sent', 'sentDate' => '2027-01-15T09:00:05.000+01:00', 'statistics' => ['globalStats' => ['delivered' => 100, 'hardBounces' => 1, 'uniqueViews' => 40, 'appleMppOpens' => 9]]])
            ->answer(200, ['id' => 77, 'status' => 'something new']);

        $status = $this->brevo->status(new CampaignReference(77));

        self::assertSame(CampaignState::Sent, $status->state);
        self::assertSame('2027-01-15T08:00:05+00:00', $status->sentAt?->setTimezone(new \DateTimeZone('UTC'))->format(DATE_ATOM));
        self::assertSame(100, $status->statistics?->delivered);
        self::assertSame(9, $status->statistics->appleMppOpens);
        self::assertSame('globalStats', $this->http->requests[0]['query']['statistics'] ?? null);
        self::assertSame(CampaignState::Unknown, $this->brevo->status(new CampaignReference(77))->state);
    }

    #[Test]
    public function aCampaignIsFoundByItsTag(): void
    {
        $this->http->answer(200, ['count' => 2, 'campaigns' => [['id' => 1, 'tag' => 'other'], ['id' => 2, 'tag' => 'uuid']]])->answer(200, ['count' => 0]);

        self::assertSame(2, $this->brevo->findByTag('uuid')?->id);
        self::assertNull($this->brevo->findByTag('uuid'));
        self::assertSame('draft', $this->http->requests[0]['query']['status'] ?? null);
    }

    #[Test]
    public function theFiveCallsOfTheSignUp(): void
    {
        $this->http->answer(201)->answer(201, ['contacts' => ['success' => ['a+b@example.org']]])
            ->answer(200, ['listIds' => [4, 5], 'emailBlacklisted' => false, 'listUnsubscribed' => [6]])->answer(404, ['code' => 'document_not_found', 'message' => 'Contact does not exist'])
            ->answer(200, ['folders' => [['id' => 2, 'name' => 'Newsletter']], 'count' => 1])
            ->answer(201, ['id' => 12]);

        $this->brevo->requestDoubleOptIn(new DoubleOptInRequest('a+b@example.org', [4], 8, 'https://example.org/confirm', ['FIRSTNAME' => 'Ada'], true));
        $this->brevo->removeFromLists('a+b@example.org', [4]);
        $contact = $this->brevo->contact('a+b@example.org');
        self::assertNull($this->brevo->contact('nobody@example.org'));
        self::assertSame('Newsletter', $this->brevo->folders()[0]->name);
        $list = $this->brevo->createList('Website', 2);

        self::assertSame([4, 5], $contact?->listIds);
        self::assertSame([6], $contact->unsubscribedListIds);
        self::assertSame(12, $list->id);
        self::assertSame([
            'POST /v3/contacts/doubleOptinConfirmation', 'POST /v3/contacts/lists/4/contacts/remove', 'GET /v3/contacts/a%2Bb%40example.org',
            'GET /v3/contacts/nobody%40example.org', 'GET /v3/contacts/folders', 'POST /v3/contacts/lists',
        ], $this->http->calls());
        self::assertSame(['email' => 'a+b@example.org', 'includeListIds' => [4], 'templateId' => 8, 'redirectionUrl' => 'https://example.org/confirm', 'attributes' => ['FIRSTNAME' => 'Ada'], 'contactPixelTrackingConsent' => true], $this->http->requests[0]['body'] ?? null);
        self::assertSame(3, $this->http->requests[0]['options']['timeout'] ?? null, 'a visitor waits three seconds at most');
        self::assertSame(['emails' => ['a+b@example.org']], $this->http->requests[1]['body'] ?? null);
        self::assertSame(['name' => 'Website', 'folderId' => 2], $this->http->requests[5]['body'] ?? null);
    }

    /**
     * @return iterable<string, array{int, array<string, string>, TransportErrorKind, bool}>
     */
    public static function errors(): iterable
    {
        yield '400' => [400, ['code' => 'missing_parameter', 'message' => 'subject is missing'], TransportErrorKind::InvalidRequest, false];
        yield '400 without credits' => [400, ['code' => 'not_enough_credits', 'message' => ''], TransportErrorKind::NoCredits, false];
        yield '401' => [401, ['code' => 'unauthorized', 'message' => 'Key not found'], TransportErrorKind::KeyRefused, false];
        yield '402' => [402, ['code' => 'not_enough_credits', 'message' => ''], TransportErrorKind::NoCredits, false];
        yield '403' => [403, ['code' => 'permission_denied', 'message' => ''], TransportErrorKind::Forbidden, false];
        yield '404' => [404, ['code' => 'document_not_found', 'message' => ''], TransportErrorKind::NotFound, false];
        yield '405' => [405, ['code' => 'method_not_allowed', 'message' => ''], TransportErrorKind::NotInPlan, false];
        yield '500' => [500, [], TransportErrorKind::ServerError, true];
        yield '504' => [504, [], TransportErrorKind::ServerError, true];
        yield '302' => [302, [], TransportErrorKind::UnexpectedAnswer, true];
    }

    /**
     * @param array<string, string> $body
     */
    #[Test]
    #[DataProvider('errors')]
    public function anErrorHasItsKind(int $status, array $body, TransportErrorKind $kind, bool $uncertain): void
    {
        $this->http->answer($status, $body);
        try {
            $this->brevo->createCampaign(self::payload());
            self::fail('An exception was expected.');
        } catch (TransportException $exception) {
            self::assertSame($kind, $exception->kind);
            self::assertSame($uncertain, $exception->kind->isUncertain());
            self::assertSame(['call' => 'createCampaign', 'kind' => $kind->value, 'status' => $status, 'code' => $body['code'] ?? '', 'message' => $body['message'] ?? ''], $exception->toLog());
            self::assertEquals($kind, TransportException::fromLog($exception->toLog())?->kind);
        }
        self::assertCount(1, $this->http->requests);
    }

    #[Test]
    public function tooManyRequestsAreNotRepeatedAndTheWaitComesFromTheHeader(): void
    {
        $this->http->answer(429, ['code' => 'too_many_requests', 'message' => 'Limit'], ['x-sib-ratelimit-limit' => '100', 'x-sib-ratelimit-remaining' => '0', 'x-sib-ratelimit-reset' => '1800']);
        try {
            $this->brevo->createCampaign(self::payload());
            self::fail('An exception was expected.');
        } catch (TransportException $exception) {
            self::assertSame(TransportErrorKind::RateLimited, $exception->kind);
            self::assertSame(1800, $exception->retryAfter);
            self::assertSame(1800, $exception->arguments()['seconds']);
        }
        self::assertCount(1, $this->http->requests);
        self::assertEqualsWithDelta(1800, $this->rateLimit->wait('/account', true), 2);
        self::assertSame(0, $this->rateLimit->wait('/contacts/lists', false), 'contacts have a limit of their own');
    }

    #[Test]
    public function theLastTenCallsAreKeptForTheEditor(): void
    {
        $this->http->answer(200, [], ['x-sib-ratelimit-remaining' => '9', 'x-sib-ratelimit-reset' => '600']);

        $this->brevo->senders();

        self::assertGreaterThan(590, $this->rateLimit->wait('/segments', false));
        self::assertSame(0, $this->rateLimit->wait('/segments', true));
    }

    #[Test]
    public function withoutAnAnswerOnlyAFailedConnectionIsCertain(): void
    {
        $this->http->failWith('cURL error 28: Operation timed out for https://api.brevo.com/v3/contacts/a%40example.org with ' . self::KEY)
            ->fail(new ConnectException('cURL error 6: Could not resolve host', new Request('GET', 'https://api.example/')));
        $kinds = [];
        for ($i = 0; $i < 2; $i++) {
            try {
                $this->brevo->contact('a@example.org');
            } catch (TransportException $exception) {
                $kinds[] = $exception->kind;
                self::assertStringNotContainsString(self::KEY, (string)$exception);
                self::assertStringNotContainsString('a%40example', $exception->getMessage());
                self::assertNull($exception->getPrevious());
            }
        }
        // Guzzle 7 gives a connection error its cURL number, a bare one is taken as "nobody knows".
        self::assertSame([TransportErrorKind::Timeout, is_callable([ConnectException::class, 'getHandlerContext']) ? TransportErrorKind::Timeout : TransportErrorKind::Unreachable], $kinds);
    }

    #[Test]
    public function aMessageOfBrevoIsCleanedOfAddressesAndKeys(): void
    {
        $this->http->answer(400, ['code' => 'invalid_parameter', 'message' => 'Contact <ada@example.org> refused for ' . self::KEY . '. ' . str_repeat('x', 400)]);
        try {
            $this->brevo->senders();
            self::fail('An exception was expected.');
        } catch (TransportException $exception) {
            self::assertStringStartsWith('Contact <(address)> refused for (key). xxx', $exception->brevoMessage);
            self::assertSame(300, mb_strlen($exception->brevoMessage));
        }
    }

    #[Test]
    public function somethingThatIsNoJsonIsUncertain(): void
    {
        $this->http->answer(200, null);
        self::assertSame([], $this->brevo->senders());
        $this->http->answer(201, []);

        $this->expectExceptionObject(new TransportException(TransportErrorKind::UnexpectedAnswer, 'createCampaign', 201));
        $this->brevo->createCampaign(self::payload());
    }

    private static function payload(string $updateFormId = ''): CampaignPayload
    {
        return new CampaignPayload('January', 3, 'News', '<p>Hi</p>', 'Preview', 'reply@example.org', [4], [], [6], 'uuid', updateFormId: $updateFormId);
    }
}
