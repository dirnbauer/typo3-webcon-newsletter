<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Signup\Femanager;

use In2code\Femanager\Domain\Model\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Cache\CacheManager;
use Webconsulting\WebconNewsletter\Backend\MasterData\FemanagerForm;
use Webconsulting\WebconNewsletter\Domain\Dto\SubscriptionRequest;
use Webconsulting\WebconNewsletter\Domain\Enum\SignupSource;
use Webconsulting\WebconNewsletter\Domain\Enum\WithdrawalSource;
use Webconsulting\WebconNewsletter\Support\Cast;
use Webconsulting\WebconNewsletter\Tests\Functional\Signup\FormTestCase;

/** Registration and profile in Desiderio's templates, sent as a browser sends them. */
final class FemanagerTest extends FormTestCase
{
    private const string REGISTER = 'tx_femanager_registration[user]';
    private const string EDIT = 'tx_femanager_edit[user]';
    private const string BOX = '[txWebconnewsletterSubscribe]';
    private const string REGISTER_FORM = './/input[@name="tx_femanager_registration[user][username]"]';
    private const string EDIT_FORM = './/input[@name="tx_femanager_edit[user][email]"]';
    private const string DELETE_FORM = './/input[@name="tx_femanager_edit[user][__identity]"] and not(.//input[@name="tx_femanager_edit[user][email]"])';
    private const string REMOVE = 'POST /v3/contacts/lists/7/contacts/remove';
    private const int MEMBER = 5;
    private const string TABLE = 'fe_users';

    protected array $coreExtensionsToLoad = ['extbase', 'fluid', 'frontend', 'workspaces', 'fluid_styled_content', 'form', 'felogin', 'rte_ckeditor'];

    protected array $testExtensionsToLoad = [
        'friendsoftypo3/content-blocks',
        'friendsoftypo3/visual-editor',
        'praetorius/vite-asset-collector',
        'webconsulting/visual-editor-enhancements',
        'webconsulting/desiderio',
        'in2code/femanager',
        __DIR__ . '/../../../..',
        __DIR__ . '/../../Fixtures/Extensions/newsletter_fixtures',
        self::PAGE_FIXTURE,
    ];

    protected array $siteSets = ['webconsulting/signup-page', 'webconsulting/webcon-newsletter-femanager', 'webconsulting/newsletter-fixtures'];

    private string $mailbox = '';

    public static function setUpBeforeClass(): void
    {
        if (!class_exists(User::class)) {
            self::markTestSkipped('femanager is not installed.');
        }
        parent::setUpBeforeClass();
    }

    protected function setUp(): void
    {
        // One file for the class: the settings of the instance are written once.
        $this->mailbox = sys_get_temp_dir() . '/webcon-newsletter-femanager-test.mbox';
        $this->configurationToUseInTestInstance['MAIL'] = ['transport' => 'mbox', 'transport_mbox_file' => $this->mailbox, 'defaultMailFromAddress' => 'members@example.org'];
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Members.csv');
    }

    protected function tearDown(): void
    {
        if (is_file($this->mailbox)) {
            unlink($this->mailbox);
        }
        parent::tearDown();
    }

    #[Test]
    public function theBoxIsInBothFormsUntickedAndNotRequired(): void
    {
        foreach (['/register' => 0, '/profile' => self::MEMBER] as $path => $member) {
            $html = (string)$this->open($path, $member)->getBody();
            self::assertSame(1, preg_match('/<input[^>]+id="femanager_field_newsletter"[^>]*>/', $html, $box), strip_tags($html));
            self::assertStringNotContainsString('checked="checked"', $box[0] ?? '');
            self::assertStringNotContainsString('required=', $box[0] ?? '');
            self::assertStringContainsString('Yes, please send me the newsletter from Test site.', $html);
            self::assertStringContainsString('New articles and news from Test site', $html);
        }
        self::assertSame([], $this->http()->calls(), 'An address that the account has not proven is not looked up.');
    }

    #[Test]
    public function aRegistrationAsksOnceAndOnlyAfterItsOwnConfirmation(): void
    {
        $this->register([self::REGISTER . self::BOX => '1']);
        self::assertSame([[], []], [$this->rows(), $this->http()->calls()], 'femanager has not confirmed the account yet.');

        $this->brevoKnowsNobody();
        $this->http()->answer(201);
        $response = $this->confirmAccount();

        $rows = $this->rows();
        self::assertSame([self::CONTACT, self::DOI], $this->http()->calls());
        self::assertCount(1, $rows);
        self::assertSame([SignupSource::FemanagerRegistration->value, self::EMAIL, '[7]'], [$rows[0]['source'], $rows[0]['email'], $rows[0]['list_ids']]);
        self::assertSame($this->member(self::EMAIL)['uid'], $rows[0]['fe_user']);
        self::assertSame(
            "Yes, please send me the newsletter from Test site. I can unsubscribe at any time using the link in each email.\nNew articles and news from Test site, sent by Test site.",
            $rows[0]['consent_text'],
        );
        self::assertStringContainsString('a confirmation email within a few minutes', $this->follow($response));
    }

    #[Test]
    public function aRegistrationWithoutTheBoxAsksNothing(): void
    {
        $this->register([]);
        $this->confirmAccount();

        self::assertSame(0, Cast::int($this->member(self::EMAIL)['disable']));
        self::assertSame([[], []], [$this->rows(), $this->http()->calls()]);
    }

    #[Test]
    public function aTickInTheProfileAsksOnce(): void
    {
        $this->brevoKnowsNobody();
        $this->http()->answer(201);

        $this->save([self::EDIT . self::BOX => '1']);

        $rows = $this->rows();
        self::assertCount(1, $rows);
        self::assertSame([SignupSource::FemanagerProfile->value, self::MEMBER, 'requested'], [$rows[0]['source'], Cast::int($rows[0]['fe_user']), $rows[0]['state']]);
        self::assertSame([self::CONTACT, self::DOI], $this->http()->calls());

        $profile = $this->open('/profile', self::MEMBER);
        self::assertStringContainsString('Your subscription: Confirmation pending: check your inbox', $this->text($profile));
        self::assertStringContainsString('href="/_newsletter/status/pending"', str_replace(self::BASE, '', (string)$profile->getBody()));
        self::assertTrue($this->isTicked($profile));
    }

    #[Test]
    public function savingWithoutTouchingTheBoxAsksNothing(): void
    {
        $this->save([self::EDIT . '[city]' => 'Vienna']);
        self::assertSame('Vienna', $this->member()['city']);
        self::assertSame([[], []], [$this->rows(), $this->http()->calls()]);

        $uid = $this->subscribed();
        $calls = count($this->http()->calls());
        $this->brevoKnows([7]);
        $this->save([self::EDIT . '[city]' => 'Graz']);

        self::assertSame('Graz', $this->member()['city']);
        self::assertSame('confirmed', $this->record($uid)->state->value);
        self::assertCount(1, $this->rows());
        self::assertSame([self::CONTACT], array_slice($this->http()->calls(), $calls), 'Reading the state is no request.');
    }

    #[Test]
    public function takingTheTickAwayWithdrawsOnce(): void
    {
        $uid = $this->subscribed();
        $calls = count($this->http()->calls());
        $this->brevoKnows([7]);
        $this->brevoKnows([7]);
        $this->http()->answer(201);

        $profile = $this->open('/profile', self::MEMBER);
        self::assertStringContainsString('Your subscription: Subscribed', $this->text($profile));
        self::assertTrue($this->isTicked($profile));
        $this->save([self::EDIT . self::BOX => '']);

        self::assertSame([self::CONTACT, self::CONTACT, self::REMOVE], array_slice($this->http()->calls(), $calls));
        self::assertSame(['withdrawn', WithdrawalSource::Profile], [$this->record($uid)->state->value, $this->record($uid)->withdrawalSource]);
    }

    #[Test]
    public function anUnsubscribeInBrevoUnticksTheBoxOnTheNextView(): void
    {
        $uid = $this->subscribed();
        $this->brevoKnows([7]);
        self::assertTrue($this->isTicked($this->open('/profile', self::MEMBER)));

        $this->forgetAnswers();
        $this->brevoKnows([], unsubscribed: [7]);
        $profile = $this->open('/profile', self::MEMBER);

        self::assertFalse($this->isTicked($profile));
        self::assertStringContainsString('Your subscription: Not subscribed', $this->text($profile));
        self::assertSame(['withdrawn', WithdrawalSource::Brevo], [$this->record($uid)->state->value, $this->record($uid)->withdrawalSource]);
        self::assertSame(0, Cast::int($this->member()['tx_webconnewsletter_subscribe']));
    }

    #[Test]
    public function whenBrevoDoesNotAnswerTheBoxStaysAsItWas(): void
    {
        $uid = $this->subscribed();
        $this->brevoKnows([7]);
        $this->open('/profile', self::MEMBER);
        $this->forgetAnswers();
        $this->http()->answer(503);

        $profile = $this->open('/profile', self::MEMBER);

        self::assertTrue($this->isTicked($profile));
        self::assertStringContainsString('cannot check your subscription right now', $this->text($profile));
        self::assertSame('confirmed', $this->record($uid)->state->value);
    }

    #[Test]
    #[TestWith(['/profile', 'will no longer be able to log in with this account. Any newsletter subscription will also end.'])]
    #[TestWith(['/de/profil', 'nicht mehr anmelden. Ein bestehendes Newsletter-Abonnement endet ebenfalls.'])]
    public function beforeAnAccountIsDeletedThePageSaysThatTheNewsletterEnds(string $path, string $sentence): void
    {
        self::assertStringContainsString($sentence, $this->text($this->open($path, self::MEMBER)));
    }

    #[Test]
    public function aDeletedAccountEndsItsNewsletter(): void
    {
        $uid = $this->subscribed();
        $this->brevoKnows([7]);
        $this->brevoKnows([7]);
        $this->http()->answer(201);

        $this->submit('/profile', self::DELETE_FORM, [
            'tx_femanager_edit[deleteConfirmation]' => Cast::string($this->member()['username']),
        ], self::MEMBER);

        self::assertSame(1, Cast::int($this->member()['deleted']));
        self::assertSame(WithdrawalSource::AccountDeleted, $this->record($uid)->withdrawalSource);
        self::assertSame(self::REMOVE, array_last($this->http()->calls()));
    }

    #[Test]
    public function aNewAddressLeavesTheOldListEntryAndIsAskedItself(): void
    {
        $uid = $this->subscribed();
        $calls = count($this->http()->calls());
        $this->brevoKnows([7]);
        $this->brevoKnows([7]);
        $this->http()->answer(201);
        $this->brevoKnowsNobody();
        $this->http()->answer(201);

        $this->save([self::EDIT . '[email]' => 'moved@example.org']);

        self::assertSame(
            [self::CONTACT, self::CONTACT, self::REMOVE, 'GET /v3/contacts/moved%40example.org', self::DOI],
            array_slice($this->http()->calls(), $calls),
        );
        self::assertSame('withdrawn', $this->record($uid)->state->value);
        $rows = $this->rows();
        self::assertSame(['moved@example.org', 'requested', 'femanager-profile'], [$rows[1]['email'], $rows[1]['state'], $rows[1]['source']]);
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function strangers(): array
    {
        return ['on the list' => [true], 'not on the list' => [false]];
    }

    /** The address of somebody else in the own profile: nothing is told, and nothing can be ended. */
    #[Test]
    #[DataProvider('strangers')]
    public function theProfileIsNoWayToAnotherPersonsSubscription(bool $isSubscribed): void
    {
        $this->save([self::EDIT . '[email]' => 'stranger@example.org']);
        self::assertStringContainsString('Your subscription: Not subscribed', $this->text($this->open('/profile', self::MEMBER)));
        self::assertSame([], $this->http()->calls());

        if ($isSubscribed) {
            $this->brevoKnows([7]);
        } else {
            $this->brevoKnowsNobody();
            $this->http()->answer(201);
        }
        $this->save([self::EDIT . self::BOX => '1']);
        self::assertStringContainsString('Confirmation pending', $this->text($this->open('/profile', self::MEMBER)));
        $calls = count($this->http()->calls());

        if ($isSubscribed) {
            $this->save([self::EDIT . self::BOX => '']);
            self::assertCount($calls, $this->http()->calls(), 'The stranger stays on the list.');
            self::assertStringContainsString('Not subscribed', $this->text($this->open('/profile', self::MEMBER)));
        }
    }

    #[Test]
    public function anAddressConfirmedInTheRegistrationShowsItsTrueState(): void
    {
        $this->register([]);
        $this->confirmAccount();
        $uid = Cast::int($this->member(self::EMAIL)['uid']);
        // Subscribed through another form of the site.
        $this->brevoKnows([7]);

        $profile = $this->open('/profile', $uid);

        self::assertTrue($this->isTicked($profile));
        self::assertStringContainsString('Your subscription: Subscribed', $this->text($profile));
    }

    #[Test]
    public function theMasterDataNameTheForm(): void
    {
        self::assertCount(1, $this->get(FemanagerForm::class)->forms($this->site()));
    }

    /**
     * @param array<string, string> $values
     */
    private function register(array $values): void
    {
        $response = $this->submit('/register', self::REGISTER_FORM, [
            self::REGISTER . '[username]' => 'newcomer',
            self::REGISTER . '[email]' => self::EMAIL,
            self::REGISTER . '[password]' => 'Secret-Word-1!',
            'tx_femanager_registration[password_repeat]' => 'Secret-Word-1!',
            self::REGISTER . '[firstName]' => 'New',
            self::REGISTER . '[lastName]' => 'Comer',
            self::REGISTER . '[terms]' => '1',
            ...$values,
        ]);
        self::assertSame(303, $response->getStatusCode(), $this->text($response));
        self::assertSame(1, Cast::int($this->member(self::EMAIL)['disable']));
    }

    /** Opens the link of femanager's mail and presses the button on its page. */
    private function confirmAccount(): ResponseInterface
    {
        $mail = quoted_printable_decode((string)file_get_contents($this->mailbox));
        self::assertGreaterThan(0, preg_match_all('#https://newsletter\.example/[^\s"<>]+#', $mail, $links));
        foreach ($links[0] as $link) {
            $link = html_entity_decode($link);
            if (str_contains(rawurldecode($link), '[workflowAction]=userConfirmation') && !str_contains($link, 'Refused')) {
                $response = $this->submit(substr($link, strlen(self::BASE)), './/input[contains(@name, "[workflowAction]")]', []);
                self::assertSame(303, $response->getStatusCode(), $this->text($response));

                return $response;
            }
        }
        self::fail('No link to confirm in: ' . $mail);
    }

    /**
     * @param array<string, string|null> $values
     */
    private function save(array $values): ResponseInterface
    {
        $response = $this->submit('/profile', self::EDIT_FORM, $values, self::MEMBER);
        self::assertSame(303, $response->getStatusCode(), $this->text($response));

        return $response;
    }

    /** The text of the page a form leads to. */
    private function follow(ResponseInterface $response): string
    {
        return $this->text($this->open(substr($response->getHeaderLine('Location'), strlen(self::BASE))));
    }

    /** The member signed up through the profile and confirmed. */
    private function subscribed(): int
    {
        $this->http()->answer(404, ['code' => 'document_not_found', 'message' => 'Contact does not exist']);
        $this->http()->answer(201);
        $result = $this->service()->request(new SubscriptionRequest(
            site: $this->site(),
            email: self::EMAIL,
            source: SignupSource::FemanagerProfile,
            sourceReference: 'femanager',
            pageUid: 21,
            languageId: 0,
            consentText: 'Yes, please.',
            frontendUser: self::MEMBER,
        ));
        self::assertGreaterThan(0, $result->consentUid);
        $this->change($result->consentUid, ['state' => 'confirmed', 'confirmed_at' => time(), 'verified_at' => time(), 'next_attempt_at' => 0]);
        $this->forgetAnswers();

        return $result->consentUid;
    }

    /** What Brevo said is kept for five minutes. */
    private function forgetAnswers(): void
    {
        $this->get(CacheManager::class)->getCache('webcon_newsletter')->flush();
    }

    private function isTicked(ResponseInterface $profile): bool
    {
        return isset($this->form((string)$profile->getBody(), self::EDIT_FORM)['fields'][self::EDIT . self::BOX])
            && $this->form((string)$profile->getBody(), self::EDIT_FORM)['fields'][self::EDIT . self::BOX] === '1';
    }

    /**
     * @return array<string, mixed>
     */
    private function member(string $email = ''): array
    {
        $query = $this->getConnectionPool()->getQueryBuilderForTable(self::TABLE);
        $query->getRestrictions()->removeAll();
        $row = $query->select('*')->from(self::TABLE)->where(
            $email === '' ? $query->expr()->eq('uid', self::MEMBER) : $query->expr()->and(
                $query->expr()->eq('email', $query->createNamedParameter($email)),
                $query->expr()->neq('uid', self::MEMBER),
            ),
        )->executeQuery()->fetchAssociative();
        self::assertIsArray($row);

        return $row;
    }
}
