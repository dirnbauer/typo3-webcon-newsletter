<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Signup;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use Webconsulting\WebconNewsletter\Domain\Dto\WithdrawalRequest;
use Webconsulting\WebconNewsletter\Domain\Enum\ConsentState;
use Webconsulting\WebconNewsletter\Domain\Enum\DeliveryState;
use Webconsulting\WebconNewsletter\Domain\Enum\StatusPage;
use Webconsulting\WebconNewsletter\Domain\Enum\SubscriptionOutcome;
use Webconsulting\WebconNewsletter\Domain\Enum\SubscriptionStateName;
use Webconsulting\WebconNewsletter\Domain\Enum\WithdrawalSource;
use Webconsulting\WebconNewsletter\Domain\ErrorCode;
use Webconsulting\WebconNewsletter\Signup\ConsentTextProvider;
use Webconsulting\WebconNewsletter\Signup\Page\StatusPageResolver;
use Webconsulting\WebconNewsletter\Signup\RequestSender;
use Webconsulting\WebconNewsletter\Signup\SignupHealth;
use Webconsulting\WebconNewsletter\Signup\StatusReport;

final class SubscriptionServiceTest extends SignupTestCase
{
    #[Test]
    public function aNewAddressGetsTheDoubleOptInAndAConsentRecord(): void
    {
        $this->brevoKnowsNobody();
        $this->http()->answer(201);

        $result = $this->request('  Person@Example.org ', consent: 'Yes, send it.', languageId: 1, client: '192.0.2.1');

        self::assertSame([SubscriptionOutcome::Accepted, StatusPage::Pending], [$result->outcome, $result->statusPage]);
        self::assertSame([self::CONTACT, self::DOI], $this->http()->calls());
        $body = $this->http()->requests[1]['body'] ?? null;
        self::assertIsArray($body);
        self::assertSame([self::EMAIL, [7], 4], [$body['email'], $body['includeListIds'], $body['templateId']]);
        self::assertSame('https://newsletter.example/_newsletter/confirm?t=' . $this->token($result->consentUid), $body['redirectionUrl']);
        self::assertArrayNotHasKey('contactPixelTrackingConsent', $body);
        $record = $this->record($result->consentUid);
        self::assertSame([ConsentState::Requested, DeliveryState::Sent, self::EMAIL, [7], 2, 1], [$record->state, $record->delivery, $record->email, $record->listIds, $record->pid, $record->languageId]);
        self::assertSame(['Yes, send it.', hash('sha256', 'Yes, send it.')], [$record->consentText, $record->consentTextHash]);
        self::assertSame('', $record->ipAddress);
    }

    #[Test]
    public function everyAddressGetsTheSameAnswer(): void
    {
        $answers = [
            'new' => function (): void {
                $this->brevoKnowsNobody();
                $this->http()->answer(201);
            },
            'subscribed' => fn() => $this->brevoKnows([7]),
            'blocked' => fn() => $this->brevoKnows(blocked: true),
            'unsubscribed' => fn() => $this->brevoKnows(unsubscribed: [7]),
            'down' => fn() => $this->http()->answer(503),
            'no answer' => fn() => $this->http()->failWith('cURL error 28'),
        ];
        $seen = [];
        foreach ($answers as $name => $script) {
            $script();
            $result = $this->request(str_replace(' ', '-', $name) . '@example.org');
            self::assertNotNull($result->statusPage, $name);
            $seen[$name] = (string)$this->get(StatusPageResolver::class)->uri($this->site(), 0, $result->statusPage);
        }

        self::assertCount(1, array_unique($seen));
        self::assertCount(1, array_filter($this->http()->calls(), static fn(string $call): bool => $call === self::DOI), 'Only the new address may get a mail.');
        self::assertNotContains('subscribed@example.org', array_column($this->rows(), 'email'), 'A foreign address that needs nothing is not kept.');
    }

    #[Test]
    public function aBrokenConfigurationShowsTheSameErrorToEverybody(): void
    {
        $this->brevoKnowsNobody();
        $this->http()->answer(404, ['code' => 'document_not_found', 'message' => 'List ID does not exist']);
        self::assertSame(StatusPage::Error, $this->request('new@example.org')->statusPage);

        $this->brevoKnows([7]);
        self::assertSame(StatusPage::Error, $this->request('subscribed@example.org')->statusPage);

        self::assertSame([ErrorCode::ListMissing], $this->get(SignupHealth::class)->errors($this->site()));
        $this->brevoKnowsNobody();
        $this->http()->answer(201);
        self::assertSame(StatusPage::Pending, $this->request('repaired@example.org')->statusPage);
        self::assertSame([], $this->get(SignupHealth::class)->errors($this->site()));
    }

    #[Test]
    public function aMissingTemplateFailsBeforeAnythingIsAskedAndCanBeSentAgain(): void
    {
        $this->writeSite(['newsletter' => [...self::LIVE['newsletter'], 'signup' => ['listIds' => ['7']]]]);

        $result = $this->request();

        self::assertSame([SubscriptionOutcome::ConfigurationError, StatusPage::Error, ErrorCode::TemplateMissing], [$result->outcome, $result->statusPage, $result->errorCode]);
        self::assertSame([], $this->http()->calls());
        self::assertSame($result->consentUid, $this->request()->consentUid, 'The same request twice is one record.');
        self::assertSame(ConsentState::Failed, $this->record($result->consentUid)->state);

        $this->writeSite(self::LIVE);
        $this->brevoKnowsNobody();
        $this->http()->answer(201);
        self::assertTrue($this->get(RequestSender::class)->sendAgain($this->site(), $result->consentUid));
        $record = $this->record($result->consentUid);
        self::assertSame([ConsentState::Requested, DeliveryState::Sent, null], [$record->state, $record->delivery, $record->errorCode]);
        self::assertFalse($this->get(RequestSender::class)->sendAgain($this->site(), $result->consentUid));
    }

    #[Test]
    public function aMissingKeyIsAnErrorAndNotADryRun(): void
    {
        putenv('BREVO_API_KEY');

        $result = $this->request();

        self::assertSame([StatusPage::Error, ErrorCode::KeyMissingOrRefused], [$result->statusPage, $result->errorCode]);
        self::assertFalse($this->get(RequestSender::class)->sendAgain($this->site(), 0));
        $this->get(RequestSender::class)->sendAgain($this->site(), $result->consentUid);
        self::assertSame(ConsentState::Failed, $this->record($result->consentUid)->state);
    }

    #[Test]
    public function aWrongInputIsShownAtTheField(): void
    {
        foreach (['', 'person', 'person@'] as $email) {
            $result = $this->request($email);
            self::assertSame([null, ErrorCode::AddressInvalid], [$result->statusPage, $result->errorCode]);
        }
        $result = $this->request(consent: ' ');
        self::assertSame([null, ErrorCode::ConsentMissing], [$result->statusPage, $result->errorCode]);

        $this->brevoKnowsNobody();
        $this->http()->answer(400, ['code' => 'invalid_parameter', 'message' => 'Invalid email address']);
        $result = $this->request();
        self::assertSame([null, ErrorCode::AddressRefused], [$result->statusPage, $result->errorCode]);
        self::assertSame([], $this->rows());
    }

    #[Test]
    public function blockedAndUnsubscribedAddressesAreKeptWithTheirCode(): void
    {
        $this->brevoKnows(blocked: true);
        $this->brevoKnows(unsubscribed: [7]);

        $blocked = $this->request('blocked@example.org');
        $left = $this->request('left@example.org');

        self::assertSame([ErrorCode::Blocked, ErrorCode::UnsubscribedEarlier], [$blocked->errorCode, $left->errorCode]);
        self::assertSame(ConsentState::Suppressed, $this->record($blocked->consentUid)->state);
        self::assertSame(ErrorCode::UnsubscribedEarlier, $this->record($left->consentUid)->errorCode);
    }

    #[Test]
    public function theSameAddressWithinTenMinutesIsOneRequest(): void
    {
        $this->brevoKnowsNobody();
        $this->http()->answer(201);
        $first = $this->request();

        self::assertSame($first->consentUid, $this->request('PERSON@example.org')->consentUid);

        self::assertCount(2, $this->http()->calls());
        // Another list in that time waits, so there is still one mail in ten minutes.
        $second = $this->request(listIds: [8]);
        self::assertSame(SubscriptionOutcome::Queued, $second->outcome);
        self::assertGreaterThan(time() + 590, $this->record($second->consentUid)->nextAttemptAt?->getTimestamp());
        self::assertCount(2, $this->http()->calls());
    }

    #[Test]
    public function oneClientCannotTryManyAddresses(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            $this->brevoKnows([7]);
            $this->request('a' . $i . '@example.org', client: '192.0.2.1');
        }

        $result = $this->request('a21@example.org', client: '192.0.2.1');

        self::assertSame([StatusPage::Pending, ErrorCode::TooManyAttempts], [$result->statusPage, $result->errorCode]);
        self::assertCount(20, $this->http()->calls());
    }

    #[Test]
    public function aTemporaryErrorIsSentAgainAndGivenUpAfterTheLastAttempt(): void
    {
        $this->http()->answer(503);
        $uid = $this->request()->consentUid;
        $gaps = [];
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $record = $this->record($uid);
            self::assertSame([ConsentState::Requested, DeliveryState::Queued, $attempt, ErrorCode::BrevoServerError], [$record->state, $record->delivery, $record->attempts, $record->errorCode]);
            $gaps[] = (int)round((($record->nextAttemptAt?->getTimestamp() ?? 0) - time()) / 60);
            $calls = count($this->http()->calls());
            $this->retry();
            self::assertCount($calls, $this->http()->calls(), 'Not before its time.');
            $this->change($uid, ['next_attempt_at' => time() - 1]);
            $this->http()->answer(503);
            $this->retry();
        }

        self::assertSame(ErrorCode::RETRY_MINUTES, [$gaps[0], array_sum(array_slice($gaps, 0, 2)), array_sum(array_slice($gaps, 0, 3)), array_sum(array_slice($gaps, 0, 4)), array_sum($gaps)]);
        $record = $this->record($uid);
        self::assertSame([ConsentState::Failed, DeliveryState::GaveUp, 6], [$record->state, $record->delivery, $record->attempts]);
    }

    #[Test]
    public function aWaitingRequestGoesOutWhenBrevoIsBack(): void
    {
        $this->http()->answer(429, [], ['x-sib-ratelimit-reset' => '900']);
        $uid = $this->request()->consentUid;
        self::assertSame(ErrorCode::BrevoRateLimit, $this->record($uid)->errorCode);
        self::assertGreaterThan(time() + 890, $this->record($uid)->nextAttemptAt?->getTimestamp());

        $this->change($uid, ['next_attempt_at' => time() - 1]);
        $this->brevoKnowsNobody();
        $this->http()->answer(201);
        $this->retry();

        self::assertSame([DeliveryState::Sent, null], [$this->record($uid)->delivery, $this->record($uid)->errorCode]);
    }

    #[Test]
    public function theAttributesWaitWithTheRequestAndGoWhenBrevoHasThem(): void
    {
        $attributes = ['FIRSTNAME' => 'Example', 'VIP' => true, 'VISITS' => 3];
        $this->brevoKnowsNobody();
        $this->http()->answer(503);
        $uid = $this->request(attributes: $attributes)->consentUid;
        self::assertSame($attributes, $this->record($uid)->attributes);

        $this->change($uid, ['next_attempt_at' => time() - 1]);
        $this->brevoKnowsNobody();
        $this->http()->answer(201);
        $this->retry();

        self::assertSame($attributes, $this->sentAttributes(3));
        self::assertNull($this->rows()[0]['attributes']);
    }

    #[Test]
    public function sendAgainSendsTheAttributesToo(): void
    {
        $this->writeSite(['newsletter' => [...self::LIVE['newsletter'], 'signup' => ['listIds' => ['7']]]]);
        $uid = $this->request(attributes: ['FIRSTNAME' => 'Example'])->consentUid;
        self::assertSame(['FIRSTNAME' => 'Example'], $this->record($uid)->attributes);

        $this->writeSite(self::LIVE);
        $this->brevoKnowsNobody();
        $this->http()->answer(201);
        $this->get(RequestSender::class)->sendAgain($this->site(), $uid);

        self::assertSame(['FIRSTNAME' => 'Example'], $this->sentAttributes(1));
        self::assertNull($this->rows()[0]['attributes']);
    }

    #[Test]
    public function aRequestThatIsNotWaitingHoldsNoAttributes(): void
    {
        $attributes = ['FIRSTNAME' => 'Example'];
        $this->brevoKnowsNobody();
        $this->http()->answer(201);
        $this->request('accepted@example.org', attributes: $attributes);
        $this->brevoKnows(blocked: true);
        $this->request('blocked@example.org', attributes: $attributes);
        $this->http()->answer(503);
        $expired = $this->request('expired@example.org', attributes: $attributes)->consentUid;
        $this->change($expired, ['requested_at' => time() - 31 * 86400]);
        $this->http()->answer(503);
        $this->request('withdrawn@example.org', attributes: $attributes);
        $this->brevoKnowsNobody();
        $this->service()->withdraw(new WithdrawalRequest($this->site(), 'withdrawn@example.org', WithdrawalSource::Profile));

        $this->expire();

        self::assertSame(['accepted@example.org', 'blocked@example.org', '', 'withdrawn@example.org'], array_column($this->rows(), 'email'));
        self::assertSame([null, null, null, null], array_column($this->rows(), 'attributes'));
    }

    #[Test]
    public function aWithdrawalTakesTheAddressOffTheListsOfTheRecordAndNoOther(): void
    {
        $uid = $this->subscribed([7, 8]);
        $this->brevoKnows([7, 8, 9]);
        $this->http()->answer(201)->answer(201);

        $result = $this->service()->withdraw(new WithdrawalRequest($this->site(), self::EMAIL, WithdrawalSource::Profile));

        self::assertSame([SubscriptionOutcome::Withdrawn, StatusPage::Unsubscribed], [$result->outcome, $result->statusPage]);
        self::assertSame(['POST /v3/contacts/lists/7/contacts/remove', 'POST /v3/contacts/lists/8/contacts/remove'], array_slice($this->http()->calls(), -2));
        $record = $this->record($uid);
        self::assertSame([ConsentState::Withdrawn, WithdrawalSource::Profile, 'Yes, please.'], [$record->state, $record->withdrawalSource, $record->consentText]);
        self::assertNotNull($record->withdrawnAt);
    }

    #[Test]
    public function oneTopicCanBeLeftAndTheOthersStay(): void
    {
        $uid = $this->subscribed([7, 8]);
        $this->brevoKnows([7, 8]);
        $this->http()->answer(201);

        $result = $this->service()->withdraw(new WithdrawalRequest($this->site(), self::EMAIL, WithdrawalSource::Profile, [8]));

        self::assertSame([ConsentState::Confirmed, [7]], [$this->record($uid)->state, $this->record($uid)->listIds]);
        self::assertSame([ConsentState::Withdrawn, [8]], [$this->record($result->consentUid)->state, $this->record($result->consentUid)->listIds]);
        self::assertSame($this->record($uid)->consentTextHash, $this->record($result->consentUid)->consentTextHash);
    }

    #[Test]
    public function aWithdrawalThatDoesNotReachBrevoIsRepeated(): void
    {
        $uid = $this->subscribed([7]);
        $this->http()->answer(503);

        $result = $this->service()->withdraw(new WithdrawalRequest($this->site(), self::EMAIL, WithdrawalSource::AccountDeleted));

        self::assertSame([SubscriptionOutcome::Queued, StatusPage::Unsubscribed], [$result->outcome, $result->statusPage]);
        self::assertSame([ConsentState::Withdrawn, DeliveryState::Queued], [$this->record($uid)->state, $this->record($uid)->delivery]);
        $this->change($uid, ['next_attempt_at' => time() - 1]);
        $this->brevoKnows([7]);
        $this->http()->answer(201);
        $this->retry();
        self::assertSame('POST /v3/contacts/lists/7/contacts/remove', array_slice($this->http()->calls(), -1)[0]);
        self::assertSame(DeliveryState::Sent, $this->record($uid)->delivery);
    }

    #[Test]
    public function somebodyWithoutARecordCanLeaveToo(): void
    {
        $this->brevoKnows([7, 9]);
        $this->http()->answer(201);

        $result = $this->service()->withdraw(new WithdrawalRequest($this->site(), self::EMAIL, WithdrawalSource::Profile));

        self::assertSame(['POST /v3/contacts/lists/7/contacts/remove'], array_slice($this->http()->calls(), 1));
        self::assertSame(ConsentState::Withdrawn, $this->record($result->consentUid)->state);
    }

    /**
     * @param list<int> $lists
     * @param list<int> $unsubscribed
     */
    #[Test]
    #[DataProvider('states')]
    public function theStateSaysWhatBrevoKnows(array $lists, bool $blocked, array $unsubscribed, SubscriptionStateName $expected): void
    {
        $this->brevoKnows($lists, $blocked, $unsubscribed);

        self::assertSame($expected, $this->service()->state($this->site(), self::EMAIL)->name);
        $again = $this->service()->state($this->site(), self::EMAIL);
        self::assertSame($expected, $again->name);
        self::assertCount(1, $this->http()->calls(), 'The second answer comes from the cache.');
    }

    /**
     * @return iterable<string, array{list<int>, bool, list<int>, SubscriptionStateName}>
     */
    public static function states(): iterable
    {
        yield 'in the list' => [[7, 99], false, [], SubscriptionStateName::Subscribed];
        yield 'in a list that is not ours' => [[99], false, [], SubscriptionStateName::NotSubscribed];
        yield 'left' => [[], false, [7], SubscriptionStateName::Unsubscribed];
        yield 'blocked' => [[7], true, [], SubscriptionStateName::Blocked];
    }

    #[Test]
    public function theStateIsUnknownOrPendingWhenBrevoDoesNotAnswer(): void
    {
        $this->http()->answer(503);
        self::assertSame(SubscriptionStateName::Unknown, $this->service()->state($this->site(), self::EMAIL)->name);

        $this->brevoKnowsNobody();
        $this->http()->answer(201);
        $this->request();
        $this->http()->answer(503);
        self::assertSame(SubscriptionStateName::Pending, $this->service()->state($this->site(), self::EMAIL)->name);
    }

    #[Test]
    public function anUnsubscribeMadeInBrevoClosesTheRecord(): void
    {
        $uid = $this->subscribed([7]);
        $this->brevoKnows(unsubscribed: [7]);

        self::assertSame(SubscriptionStateName::Unsubscribed, $this->service()->state($this->site(), self::EMAIL)->name);

        self::assertSame([ConsentState::Withdrawn, WithdrawalSource::Brevo], [$this->record($uid)->state, $this->record($uid)->withdrawalSource]);
    }

    #[Test]
    public function anUnconfirmedRequestLosesItsAddressAfterItsLifetime(): void
    {
        $this->brevoKnowsNobody();
        $this->http()->answer(201);
        $old = $this->request('old@example.org')->consentUid;
        $this->brevoKnowsNobody();
        $this->http()->answer(201);
        $confirmed = $this->request('confirmed@example.org')->consentUid;
        $this->brevoKnows(blocked: true);
        $blocked = $this->request('blocked@example.org')->consentUid;
        $this->brevoKnowsNobody();
        $this->http()->answer(201);
        $young = $this->request('young@example.org')->consentUid;
        foreach ([$old, $confirmed, $blocked] as $uid) {
            $this->change($uid, ['requested_at' => time() - 31 * 86400]);
        }
        $this->change($young, ['requested_at' => time() - 29 * 86400]);
        $this->brevoKnowsNobody();
        // Confirmed at Brevo, but the browser was closed before the way back.
        $this->brevoKnows([7]);

        $this->expire();

        self::assertSame([ConsentState::Expired, ''], [$this->record($old)->state, $this->record($old)->email]);
        self::assertSame([ConsentState::Confirmed, 'confirmed@example.org'], [$this->record($confirmed)->state, $this->record($confirmed)->email]);
        self::assertSame([ConsentState::Expired, ''], [$this->record($blocked)->state, $this->record($blocked)->email]);
        self::assertSame(ConsentState::Requested, $this->record($young)->state);
    }

    #[Test]
    public function aNewConsentTextChangesTheHashOfNewRecordsOnly(): void
    {
        $provider = $this->get(ConsentTextProvider::class);
        $text = $provider->forLanguage($this->site(), 1);
        self::assertStringContainsString('Test site', $text->consent);
        $this->brevoKnowsNobody();
        $this->http()->answer(201);
        $first = $this->request('a@example.org', consent: $text->consent)->consentUid;

        $this->writeSite(['newsletter' => [...self::LIVE['newsletter'], 'texts' => ['de' => ['consent' => 'Ja, bitte.']]]]);
        $changed = $provider->forLanguage($this->site(), 1);
        $this->brevoKnowsNobody();
        $this->http()->answer(201);
        $second = $this->request('b@example.org', consent: $changed->consent)->consentUid;

        self::assertSame($text->hash(), $this->record($first)->consentTextHash);
        self::assertSame($changed->hash(), $this->record($second)->consentTextHash);
        self::assertNotSame($text->hash(), $changed->hash());
    }

    #[Test]
    public function everyErrorCodeHasItsTexts(): void
    {
        $language = $this->get(LanguageServiceFactory::class)->create('en');
        foreach (ErrorCode::cases() as $code) {
            self::assertNotSame('', $language->sL($code->visitorLabel()), $code->value);
            self::assertNotSame('', $language->sL($code->editorLabel()), $code->value);
        }
    }

    #[Test]
    public function theStatusReportNamesTheProblem(): void
    {
        $report = $this->get(StatusReport::class);
        self::assertSame('Ready', $report->getStatus()['test']->getValue());

        $this->writeSite(['newsletter' => [...self::LIVE['newsletter'], 'signup' => ['listIds' => ['7']]]]);
        $status = $report->getStatus()['test'];
        self::assertStringContainsString('NL-5002', $status->getMessage());
        self::assertStringContainsString('No request is waiting.', $status->getMessage());
    }

    private function sentAttributes(int $request): mixed
    {
        $body = $this->http()->requests[$request]['body'] ?? null;

        return is_array($body) ? $body['attributes'] ?? null : null;
    }

    /**
     * @param list<int> $lists
     */
    private function subscribed(array $lists): int
    {
        $this->brevoKnowsNobody();
        $this->http()->answer(201);
        $uid = $this->request(listIds: $lists)->consentUid;
        $this->change($uid, ['state' => 'confirmed', 'confirmed_at' => time(), 'verified_at' => time()]);

        return $uid;
    }
}
