<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit\Preflight;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Cache\Backend\TransientMemoryBackend;
use TYPO3\CMS\Core\Cache\Frontend\VariableFrontend;
use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Configuration\CompanyData;
use Webconsulting\WebconNewsletter\Configuration\DesignData;
use Webconsulting\WebconNewsletter\Configuration\LegalData;
use Webconsulting\WebconNewsletter\Configuration\MasterData;
use Webconsulting\WebconNewsletter\Configuration\UtmData;
use Webconsulting\WebconNewsletter\Contract\AccountDirectoryInterface;
use Webconsulting\WebconNewsletter\Contract\CollectorInterface;
use Webconsulting\WebconNewsletter\Contract\PreflightCheckInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\Candidate;
use Webconsulting\WebconNewsletter\Domain\Dto\DirectoryRead;
use Webconsulting\WebconNewsletter\Domain\Dto\EarlierUse;
use Webconsulting\WebconNewsletter\Domain\Dto\EmailDocument;
use Webconsulting\WebconNewsletter\Domain\Dto\FooterData;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Dto\RecipientList;
use Webconsulting\WebconNewsletter\Domain\Dto\RenderedEmail;
use Webconsulting\WebconNewsletter\Domain\Dto\SegmentCount;
use Webconsulting\WebconNewsletter\Domain\Dto\Sender;
use Webconsulting\WebconNewsletter\Domain\Dto\SendingDomain;
use Webconsulting\WebconNewsletter\Domain\Dto\TransportDecision;
use Webconsulting\WebconNewsletter\Domain\Enum\CheckState;
use Webconsulting\WebconNewsletter\Domain\Enum\LeftOutReason;
use Webconsulting\WebconNewsletter\Domain\Enum\PreflightStage;
use Webconsulting\WebconNewsletter\Domain\Enum\TrackingDecision;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportName;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportReason;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Model\IssueItem;
use Webconsulting\WebconNewsletter\Legal\LawProfile;
use Webconsulting\WebconNewsletter\Preflight\Check\ApprovedContentCheck;
use Webconsulting\WebconNewsletter\Preflight\Check\CompanyDataCheck;
use Webconsulting\WebconNewsletter\Preflight\Check\EarlierIssueCheck;
use Webconsulting\WebconNewsletter\Preflight\Check\ImagesCheck;
use Webconsulting\WebconNewsletter\Preflight\Check\ImageWeightCheck;
use Webconsulting\WebconNewsletter\Preflight\Check\ItemCountCheck;
use Webconsulting\WebconNewsletter\Preflight\Check\ItemsCheck;
use Webconsulting\WebconNewsletter\Preflight\Check\ItemsPublishedCheck;
use Webconsulting\WebconNewsletter\Preflight\Check\LegalPagesCheck;
use Webconsulting\WebconNewsletter\Preflight\Check\LinksCheck;
use Webconsulting\WebconNewsletter\Preflight\Check\ListUnsubscribeCheck;
use Webconsulting\WebconNewsletter\Preflight\Check\PreheaderCheck;
use Webconsulting\WebconNewsletter\Preflight\Check\ProcessingAgreementCheck;
use Webconsulting\WebconNewsletter\Preflight\Check\PublicBaseCheck;
use Webconsulting\WebconNewsletter\Preflight\Check\RecipientsCheck;
use Webconsulting\WebconNewsletter\Preflight\Check\SenderCheck;
use Webconsulting\WebconNewsletter\Preflight\Check\SizeCheck;
use Webconsulting\WebconNewsletter\Preflight\Check\SubjectCheck;
use Webconsulting\WebconNewsletter\Preflight\Check\SubjectLengthCheck;
use Webconsulting\WebconNewsletter\Preflight\Check\TemplateTagsCheck;
use Webconsulting\WebconNewsletter\Preflight\Check\TestMailCheck;
use Webconsulting\WebconNewsletter\Preflight\Check\TrackingCheck;
use Webconsulting\WebconNewsletter\Preflight\Check\UnsubscribeLinkCheck;
use Webconsulting\WebconNewsletter\Preflight\Check\UnsubscribeTextCheck;
use Webconsulting\WebconNewsletter\Preflight\DetailText;
use Webconsulting\WebconNewsletter\Preflight\UrlProbe;
use Webconsulting\WebconNewsletter\Source\EarlierIssueLookup;
use Webconsulting\WebconNewsletter\Tests\Support\ScriptedRequestFactory;

/** Every row of the checks table (plan, section 8), passing and failing. */
final class CheckTest extends TestCase
{
    private const string LINK = '<a href="{{ unsubscribe }}">Unsubscribe</a>';

    /**
     * Checks without services: the class, the context, the label that has to come back.
     *
     * @return iterable<string, array{class-string<PreflightCheckInterface>, array<string, mixed>, CheckState, string}>
     */
    public static function plainChecks(): iterable
    {
        [$passed, $warning, $blocking] = [CheckState::Passed, CheckState::Warning, CheckState::Blocking];
        $yesterday = new \DateTimeImmutable('yesterday');
        $html = static fn(string $body): RenderedEmail => new RenderedEmail('<!doctype html><html><body>' . $body . '</body></html>', 'Text {{ unsubscribe }}');

        yield 'subject' => [SubjectCheck::class, [], $passed, 'subject.passed'];
        yield 'subject missing' => [SubjectCheck::class, ['issue' => ['subject' => '']], $blocking, 'subject.missing'];
        yield 'subject of 60 characters' => [SubjectLengthCheck::class, ['issue' => ['subject' => str_repeat('ü', 60)]], $passed, 'subjectLength.passed'];
        yield 'subject of 61 characters' => [SubjectLengthCheck::class, ['issue' => ['subject' => str_repeat('ü', 61)]], $warning, 'subjectLength.warning'];
        yield 'preheader' => [PreheaderCheck::class, ['preheader' => 'Preview'], $passed, 'preheader.passed'];
        yield 'preheader missing' => [PreheaderCheck::class, ['preheader' => ''], $warning, 'preheader.warning'];

        yield 'unsubscribe link' => [UnsubscribeLinkCheck::class, [], $passed, 'unsubscribeLink.passed'];
        yield 'unsubscribe link without spaces' => [UnsubscribeLinkCheck::class, ['email' => $html('<a href="{{unsubscribe}}"><span>Unsubscribe</span></a>')], $passed, 'unsubscribeLink.passed'];
        yield 'unsubscribe link removed' => [UnsubscribeLinkCheck::class, ['email' => $html('<p>Bye</p>')], $blocking, 'unsubscribeLink.blocking'];
        yield 'unsubscribe tag outside a link' => [UnsubscribeLinkCheck::class, ['email' => $html('<p>{{ unsubscribe }}</p><a href="https://example.org">x</a>')], $blocking, 'unsubscribeLink.blocking'];
        yield 'unsubscribe tag as text of another link' => [UnsubscribeLinkCheck::class, ['email' => $html('<a href="https://example.org">{{ unsubscribe }}</a>')], $blocking, 'unsubscribeLink.blocking'];
        yield 'unsubscribe link in a comment' => [UnsubscribeLinkCheck::class, ['email' => $html('<!-- ' . self::LINK . ' -->')], $blocking, 'unsubscribeLink.blocking'];
        yield 'unsubscribe link without words' => [UnsubscribeLinkCheck::class, ['email' => $html('<a href="{{ unsubscribe }}">&nbsp;</a>')], $blocking, 'unsubscribeLink.blocking'];
        foreach (['display: none', 'font-size:0', 'color:red; VISIBILITY:hidden', 'opacity:0'] as $style) {
            yield 'unsubscribe link hidden by ' . $style => [UnsubscribeLinkCheck::class, ['email' => $html('<div style="' . $style . '"><p>' . self::LINK . '</p></div>')], $blocking, 'unsubscribeLink.blocking'];
        }
        yield 'unsubscribe link, slightly transparent' => [UnsubscribeLinkCheck::class, ['email' => $html('<p style="opacity:0.8;font-size:14px">' . self::LINK . '</p>')], $passed, 'unsubscribeLink.passed'];
        yield 'unsubscribe text' => [UnsubscribeTextCheck::class, [], $passed, 'unsubscribeText.passed'];
        yield 'unsubscribe text missing' => [UnsubscribeTextCheck::class, ['email' => new RenderedEmail(self::LINK, 'Text')], $blocking, 'unsubscribeText.blocking'];

        yield 'allowed tags' => [TemplateTagsCheck::class, ['email' => $html(self::LINK . '<a href="{{ mirror }}">Web</a> { one } &#123;&#123; x }}')], $passed, 'templateTags.passed'];
        yield 'preferences without a form' => [TemplateTagsCheck::class, ['email' => $html(self::LINK . '<a href="{{ update_profile }}">Manage</a>')], $blocking, 'templateTags.blocking'];
        yield 'preferences with a form' => [TemplateTagsCheck::class, ['email' => $html(self::LINK . '<a href="{{ update_profile }}">Manage</a>'), 'updateFormId' => '0123456789abcdef01234567'], $passed, 'templateTags.passed'];
        yield 'another tag' => [TemplateTagsCheck::class, ['email' => $html(self::LINK . '{{ contact.EMAIL }}')], $blocking, 'templateTags.blocking'];
        yield 'a command' => [TemplateTagsCheck::class, ['email' => $html('{% if 1 %}')], $blocking, 'templateTags.blocking'];
        yield 'a tag in the subject' => [TemplateTagsCheck::class, ['issue' => ['subject' => 'Hi {{ contact.FIRSTNAME }}']], $blocking, 'templateTags.blocking'];

        $item = ['title' => 'A', 'text' => 'Text'];
        yield 'items' => [ItemsCheck::class, ['items' => [$item]], $passed, 'items.passed'];
        yield 'no items' => [ItemsCheck::class, ['items' => []], $blocking, 'items.none'];
        yield 'item without a text' => [ItemsCheck::class, ['items' => [$item, ['title' => 'B', 'text' => ' ']]], $blocking, 'items.noText'];
        yield 'item with an open draft' => [ItemsCheck::class, ['items' => [['ai_state' => 'draft', ...$item]]], $blocking, 'items.openDraft'];
        yield '12 items' => [ItemCountCheck::class, ['items' => array_fill(0, 12, $item)], $passed, 'itemCount.passed'];
        yield '13 items' => [ItemCountCheck::class, ['items' => array_fill(0, 13, $item)], $warning, 'itemCount.warning'];
        yield '41 items' => [ItemCountCheck::class, ['items' => array_fill(0, 41, $item)], $blocking, 'itemCount.blocking'];

        $size = static fn(int $bytes): RenderedEmail => new RenderedEmail(str_repeat('x', $bytes), '');
        yield 'below 80 KB' => [SizeCheck::class, ['email' => $size(80 * 1024 - 1)], $passed, 'size.passed'];
        yield '80 KB' => [SizeCheck::class, ['email' => $size(80 * 1024)], $warning, 'size.warning'];
        yield '100 KB' => [SizeCheck::class, ['email' => $size(100 * 1024)], $blocking, 'size.blocking'];

        yield 'tracking off, verified' => [TrackingCheck::class, ['legal' => new LegalData(tracking: TrackingDecision::Off, trackingVerifiedDate: $yesterday)], $passed, 'tracking.off'];
        yield 'tracking with consent' => [TrackingCheck::class, ['legal' => new LegalData(tracking: TrackingDecision::Consent)], $passed, 'tracking.consent'];
        yield 'tracking undecided' => [TrackingCheck::class, [], $blocking, 'tracking.undecided'];
        yield 'tracking off, not verified' => [TrackingCheck::class, ['legal' => new LegalData(tracking: TrackingDecision::Off)], $blocking, 'tracking.notVerified'];

        yield 'agreement' => [ProcessingAgreementCheck::class, ['live' => true, 'legal' => new LegalData(processingAgreementDate: $yesterday)], $passed, 'processingAgreement.passed'];
        yield 'agreement missing' => [ProcessingAgreementCheck::class, ['live' => true], $blocking, 'processingAgreement.blocking'];
        yield 'agreement in the future' => [ProcessingAgreementCheck::class, ['live' => true, 'legal' => new LegalData(processingAgreementDate: new \DateTimeImmutable('+2 days'))], $blocking, 'processingAgreement.blocking'];
        yield 'agreement in the dry run' => [ProcessingAgreementCheck::class, [], $passed, 'dryRun'];
        yield 'headers seen' => [ListUnsubscribeCheck::class, ['live' => true, 'legal' => new LegalData(listUnsubscribeSeenDate: $yesterday)], $passed, 'listUnsubscribe.passed'];
        yield 'headers not seen' => [ListUnsubscribeCheck::class, ['live' => true], $blocking, 'listUnsubscribe.blocking'];
        yield 'headers in the dry run' => [ListUnsubscribeCheck::class, [], $passed, 'dryRun'];

        foreach (['https://www.webconsulting.at/' => $passed, 'https://8.8.8.8/' => $passed, 'https://localhost/' => $blocking, 'https://lab.ddev.site/' => $blocking, 'https://intranet/' => $blocking, 'https://192.168.1.5/' => $blocking, 'https://[::1]/' => $blocking, 'https://site.test/' => $blocking] as $base => $state) {
            yield 'base ' . $base => [PublicBaseCheck::class, ['live' => true, 'base' => $base], $state, $state === $passed ? 'publicBase.passed' : 'publicBase.blocking'];
        }
        yield 'local base in the dry run' => [PublicBaseCheck::class, ['base' => 'https://localhost/'], $passed, 'dryRun'];

        yield 'tested' => [TestMailCheck::class, ['issue' => ['test_sent_at' => 200, 'edited_at' => 100]], $passed, 'testMail.passed'];
        yield 'changed after the test' => [TestMailCheck::class, ['issue' => ['test_sent_at' => 100, 'edited_at' => 200]], $warning, 'testMail.warning'];
        yield 'never tested' => [TestMailCheck::class, [], $warning, 'testMail.warning'];

        $approved = new RenderedEmail('approved', '');
        yield 'before the approval' => [ApprovedContentCheck::class, [], $passed, 'approvedContent.later'];
        yield 'approved content' => [ApprovedContentCheck::class, ['stage' => PreflightStage::Handover, 'email' => $approved, 'issue' => ['content_hash' => $approved->hash()]], $passed, 'approvedContent.passed'];
        yield 'changed content' => [ApprovedContentCheck::class, ['stage' => PreflightStage::Handover, 'issue' => ['content_hash' => $approved->hash()]], $blocking, 'approvedContent.blocking'];
        yield 'no approved hash' => [ApprovedContentCheck::class, ['stage' => PreflightStage::Handover], $blocking, 'approvedContent.blocking'];
    }

    /**
     * @param class-string<PreflightCheckInterface> $check
     * @param array<string, mixed> $setup
     */
    #[Test]
    #[DataProvider('plainChecks')]
    public function aCheckWithoutServices(string $check, array $setup, CheckState $state, string $label): void
    {
        self::assertResult($state, $label, (new $check())->check(self::context(...$setup)));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, CheckState, string}>
     */
    public static function recipients(): iterable
    {
        $consent = ['consent_confirmed_at' => 100];
        yield 'a list with contacts' => [['list_ids' => [1], ...$consent], CheckState::Passed, 'recipients.passed'];
        yield 'a segment with contacts' => [['segment_ids' => [5], ...$consent], CheckState::Passed, 'recipients.passed'];
        yield 'nothing chosen' => [$consent, CheckState::Blocking, 'recipients.none'];
        yield 'no consent statement' => [['list_ids' => [1]], CheckState::Blocking, 'recipients.consent'];
        yield 'an empty list' => [['list_ids' => [2], ...$consent], CheckState::Blocking, 'recipients.empty'];
        yield 'a list that is gone' => [['list_ids' => [1, 9], ...$consent], CheckState::Blocking, 'recipients.gone'];
        yield 'a segment still counting' => [['segment_ids' => [6], ...$consent], CheckState::Warning, 'recipients.counting'];
    }

    /**
     * @param array<string, mixed> $issue
     */
    #[Test]
    #[DataProvider('recipients')]
    public function theRecipients(array $issue, CheckState $state, string $label): void
    {
        $directory = self::createStub(AccountDirectoryInterface::class);
        $directory->method('lists')->willReturn(new DirectoryRead([new RecipientList(1, 'A', 1, 10), new RecipientList(2, 'B', 1, 0)], null));
        $directory->method('segmentCount')->willReturnCallback(static fn(Site $site, int $id): DirectoryRead => new DirectoryRead(new SegmentCount($id, $id === 5 ? 3 : null, $id === 5 ? 'computed' : 'inProgress'), null));

        self::assertResult($state, $label, (new RecipientsCheck($directory))->check(self::context(issue: $issue)));
    }

    #[Test]
    public function recipientsThatCannotBeReadBlock(): void
    {
        $directory = self::createStub(AccountDirectoryInterface::class);
        $directory->method('lists')->willReturn(new DirectoryRead(null, null));

        self::assertResult(CheckState::Blocking, 'recipients.unread', (new RecipientsCheck($directory))->check(self::context(issue: ['list_ids' => [1], 'consent_confirmed_at' => 1])));
    }

    /**
     * @return iterable<string, array{int, string, bool, CheckState, string}>
     */
    public static function senders(): iterable
    {
        yield 'active and authenticated' => [1, 'r@example.org', true, CheckState::Passed, 'sender.passed'];
        yield 'not active' => [2, 'r@example.org', true, CheckState::Blocking, 'sender.inactive'];
        yield 'gone' => [9, 'r@example.org', true, CheckState::Blocking, 'sender.inactive'];
        yield 'domain not authenticated' => [3, 'r@example.org', true, CheckState::Blocking, 'sender.domain'];
        yield 'none' => [0, 'r@example.org', false, CheckState::Blocking, 'sender.none'];
        yield 'no reply-to' => [1, '', false, CheckState::Blocking, 'sender.noReplyTo'];
        yield 'dry run' => [9, 'r@example.org', false, CheckState::Passed, 'dryRun'];
    }

    #[Test]
    #[DataProvider('senders')]
    public function theSender(int $sender, string $replyTo, bool $live, CheckState $state, string $label): void
    {
        $directory = self::createStub(AccountDirectoryInterface::class);
        $directory->method('senders')->willReturn(new DirectoryRead([new Sender(1, 'A', 'a@Example.org', true), new Sender(2, 'B', 'b@example.org', false), new Sender(3, 'C', 'c@example.net', true)], null));
        $directory->method('domains')->willReturn(new DirectoryRead([new SendingDomain(1, 'example.org', true, true), new SendingDomain(2, 'example.net', false, true)], null));

        self::assertResult($state, $label, (new SenderCheck($directory))->check(self::context(issue: ['sender_id' => $sender, 'reply_to' => $replyTo], live: $live)));
    }

    #[Test]
    public function theItemsAreStillPublished(): void
    {
        $collector = self::createStub(CollectorInterface::class);
        $collector->method('recheck')->willReturnCallback(static fn(Issue $issue, IssueItem $item): ?Candidate => match ($item->title) {
            'Fine' => new Candidate('pages', 'pages', 1, 'Fine'),
            'Hidden' => (new Candidate('pages', 'pages', 1, 'Hidden'))->leftOut(LeftOutReason::Hidden),
            default => null,
        });
        $check = new ItemsPublishedCheck($collector, self::labels());

        self::assertResult(CheckState::Passed, 'itemsPublished.passed', $check->check(self::context(items: [['title' => 'Fine']])));
        $result = $check->check(self::context(items: [['title' => 'Fine'], ['title' => 'Hidden'], ['title' => 'Gone']]));
        self::assertResult(CheckState::Blocking, 'itemsPublished.blocking', $result);
        self::assertSame(['Hidden: webcon_newsletter.domain:leftOut.hidden', 'Gone: webcon_newsletter.preflight:itemsPublished.gone'], $result->details);
    }

    #[Test]
    public function anItemOfAnEarlierIssueIsAWarning(): void
    {
        $lookup = self::createStub(EarlierIssueLookup::class);
        $lookup->method('find')->willReturn(['pages:7' => new EarlierUse(1, 'December', new \DateTimeImmutable('2026-12-15'))]);
        $check = new EarlierIssueCheck($lookup);

        self::assertResult(CheckState::Passed, 'earlierIssue.passed', $check->check(self::context(items: [['title' => 'New', 'record_table' => 'pages', 'record_uid' => 8]])));
        $result = $check->check(self::context(items: [['title' => 'Old', 'record_table' => 'pages', 'record_uid' => 7]]));
        self::assertResult(CheckState::Warning, 'earlierIssue.warning', $result);
        self::assertSame(['Old: December (2026-12-15)'], $result->details);
    }

    #[Test]
    public function theCompanyData(): void
    {
        $check = new CompanyDataCheck(self::labels());
        $legal = new LegalData([LawProfile::Austria]);
        $company = new CompanyData('Example GmbH', 'Street 1', '1010', 'Vienna', registerCourt: 'Court', registerNumber: 'FN 1', mediaOwner: 'Example GmbH', publisher: 'Example GmbH', email: 'a@example.org');
        $trader = new CompanyData('Ada Example', 'Street 1', '1010', 'Vienna', mediaOwner: 'Ada', publisher: 'Ada', email: 'a@example.org');

        self::assertResult(CheckState::Passed, 'companyData.passed', $check->check(self::context(legal: $legal, company: $company)));
        self::assertResult(CheckState::Warning, 'companyData.register', $check->check(self::context(legal: $legal, company: $trader)));
        $result = $check->check(self::context(legal: new LegalData([LawProfile::Germany]), company: $company));
        self::assertResult(CheckState::Blocking, 'companyData.blocking', $result);
        self::assertSame(['webcon_newsletter.preflight:field.representatives'], $result->details);
    }

    #[Test]
    public function theLegalPages(): void
    {
        $footer = new FooterData(imprintUrl: 'https://example.org/imprint', privacyUrl: 'https://example.org/privacy');
        $legal = new LegalData(imprintPid: 3, privacyPid: 4);
        $check = static fn(ScriptedRequestFactory $http, LegalData $legal, FooterData $footer): PreflightResult => (new LegalPagesCheck(self::probe($http)))->check(self::context(legal: $legal, footer: $footer));

        self::assertResult(CheckState::Passed, 'legalPages.passed', $check((new ScriptedRequestFactory())->answer(200)->answer(200), $legal, $footer));
        self::assertResult(CheckState::Blocking, 'legalPages.notSet', $check(new ScriptedRequestFactory(), new LegalData(imprintPid: 3), $footer));
        self::assertResult(CheckState::Blocking, 'legalPages.noUrl', $check(new ScriptedRequestFactory(), $legal, new FooterData()));
        self::assertResult(CheckState::Blocking, 'legalPages.blocking', $check((new ScriptedRequestFactory())->answer(200)->answer(404)->answer(404), $legal, $footer));
        self::assertResult(CheckState::Warning, 'legalPages.warning', $check((new ScriptedRequestFactory())->failWith('timed out')->answer(200), $legal, $footer));
    }

    #[Test]
    public function theLinks(): void
    {
        $check = static fn(string $html, ScriptedRequestFactory $http): PreflightResult => (new LinksCheck(self::probe($http)))->check(self::context(email: new RenderedEmail($html, '')));
        $good = '<a href="https://example.org/a#part">A</a><a href="https://example.org/a">A again</a><a href="mailto:a@example.org">M</a><a href="tel:+431">T</a>' . self::LINK;

        $http = (new ScriptedRequestFactory())->answer(200);
        self::assertResult(CheckState::Passed, 'links.passed', $check($good, $http));
        self::assertSame(['HEAD /a'], $http->calls(), 'one address is asked once');

        self::assertResult(CheckState::Passed, 'links.passed', $check('<a href="https://example.org/a">A</a>', (new ScriptedRequestFactory())->answer(405)->answer(200)));
        $result = $check('<a href="https://example.org/gone">A</a><a href="/relative">B</a><a href="http://example.org/">C</a>', (new ScriptedRequestFactory())->answer(404)->answer(404));
        self::assertResult(CheckState::Blocking, 'links.blocking', $result);
        self::assertSame(['https://example.org/gone (404)', '/relative', 'http://example.org/'], $result->details);
        self::assertResult(CheckState::Warning, 'links.warning', $check('<a href="https://example.org/slow">A</a>', (new ScriptedRequestFactory())->failWith('timed out')));
    }

    #[Test]
    public function theImages(): void
    {
        $check = static fn(string $html, ScriptedRequestFactory $http): PreflightResult => (new ImagesCheck(self::probe($http), self::labels()))->check(self::context(email: new RenderedEmail($html, '')));
        $image = '<img src="https://example.org/a.jpg" alt="A cat">';
        $jpeg = ['content-type' => 'image/jpeg; charset=binary'];

        self::assertResult(CheckState::Passed, 'images.passed', $check($image, (new ScriptedRequestFactory())->answer(200, null, $jpeg)));
        self::assertResult(CheckState::Blocking, 'images.blocking', $check($image, (new ScriptedRequestFactory())->answer(200, null, ['content-type' => 'image/webp'])));
        self::assertResult(CheckState::Blocking, 'images.blocking', $check($image, (new ScriptedRequestFactory())->answer(404)->answer(404)));
        self::assertResult(CheckState::Blocking, 'images.blocking', $check('<img src="https://example.org/a.jpg">', new ScriptedRequestFactory()));
        self::assertResult(CheckState::Blocking, 'images.blocking', $check('<img src="/a.jpg" alt="A">', new ScriptedRequestFactory()));
        self::assertResult(CheckState::Warning, 'images.warning', $check($image, (new ScriptedRequestFactory())->failWith('timed out')));
    }

    #[Test]
    public function theWeightOfTheImages(): void
    {
        $html = '<img src="https://example.org/a.jpg" alt="A"><img src="https://example.org/b.jpg" alt="B">';
        $check = static fn(int $bytes): PreflightResult => (new ImageWeightCheck(self::probe((new ScriptedRequestFactory())->answer(200, null, ['content-length' => (string)$bytes])->answer(200, null, ['content-length' => '1']))))
            ->check(self::context(email: new RenderedEmail($html, '')));

        self::assertResult(CheckState::Passed, 'imageWeight.passed', $check(1024 * 1024 - 1));
        self::assertResult(CheckState::Warning, 'imageWeight.warning', $check(1024 * 1024));
    }

    #[Test]
    public function positionsAndIdentifiersAreUnique(): void
    {
        $checks = [];
        foreach (glob(__DIR__ . '/../../../Classes/Preflight/Check/*Check.php') ?: [] as $file) {
            $name = 'Webconsulting\\WebconNewsletter\\Preflight\\Check\\' . basename($file, '.php');
            self::assertTrue(class_exists($name));
            $class = new \ReflectionClass($name);
            $check = $class->isAbstract() ? null : $class->newInstanceWithoutConstructor();
            if ($check instanceof PreflightCheckInterface) {
                $checks[$check->getIdentifier()] = $check->getPosition();
            }
        }

        self::assertCount(24, $checks);
        self::assertCount(24, array_unique($checks));
    }

    private static function assertResult(CheckState $state, string $label, PreflightResult $result): void
    {
        self::assertSame(['webcon_newsletter.preflight:' . $label, $state], [$result->message, $result->state]);
    }

    private static function probe(ScriptedRequestFactory $http): UrlProbe
    {
        return new UrlProbe($http, new VariableFrontend('test', new TransientMemoryBackend()));
    }

    private static function labels(): DetailText
    {
        $text = self::createStub(DetailText::class);
        $text->method('translate')->willReturnArgument(0);

        return $text;
    }

    /**
     * An issue that passes every check but those about data the test leaves out.
     *
     * @param array<string, mixed> $issue
     * @param list<array<string, mixed>> $items
     */
    private static function context(
        array $issue = [],
        array $items = [],
        ?RenderedEmail $email = null,
        ?LegalData $legal = null,
        ?CompanyData $company = null,
        ?FooterData $footer = null,
        string $preheader = 'Preview',
        bool $live = false,
        PreflightStage $stage = PreflightStage::Checks,
        string $base = 'https://www.example.com/',
        string $updateFormId = '',
    ): PreflightContext {
        $site = new Site('test', 1, ['base' => $base]);
        $model = Issue::fromRow(['uid' => 1, 'title' => 'January', 'subject' => 'News', 'issue_date' => '2027-01-15', ...$issue]);

        return new PreflightContext(
            issue: $model,
            items: array_map(IssueItem::fromRow(...), $items),
            site: $site,
            masterData: new MasterData('test', company: $company ?? new CompanyData(), legal: $legal ?? new LegalData(), updateFormId: $updateFormId),
            document: new EmailDocument($model, $site, $site->getDefaultLanguage(), 'January', $model->issueDate, $model->subject, $preheader, '', '', [], $footer ?? new FooterData(), 'b0', new DesignData(), new UtmData(), 'Site'),
            email: $email ?? new RenderedEmail(self::LINK, 'Text {{ unsubscribe }}'),
            transport: $live ? new TransportDecision(TransportName::Brevo, TransportReason::Live) : new TransportDecision(TransportName::DryRun, TransportReason::Configured),
            stage: $stage,
        );
    }
}
