<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Source;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Webconsulting\WebconNewsletter\Domain\Dto\Candidate;
use Webconsulting\WebconNewsletter\Domain\Dto\SourceSelection;
use Webconsulting\WebconNewsletter\Domain\Enum\AgeDirection;
use Webconsulting\WebconNewsletter\Domain\Enum\LeftOutReason;
use Webconsulting\WebconNewsletter\Domain\Enum\SourceMode;
use Webconsulting\WebconNewsletter\Domain\Enum\TextSource;

final class PagesSourceTest extends SourceTestCase
{
    /**
     * @return iterable<string, array{array<string, mixed>, array<string, mixed>, LeftOutReason|null}>
     */
    public static function rules(): iterable
    {
        yield 'a public page' => [[], [], null];
        yield 'deleted' => [['deleted' => 1], [], LeftOutReason::Hidden];
        yield 'hidden' => [['hidden' => 1], [], LeftOutReason::Hidden];
        yield 'hidden above, for subpages too' => [[], ['hidden' => 1, 'extendToSubpages' => 1], LeftOutReason::Hidden];
        yield 'hidden above, not for subpages' => [[], ['hidden' => 1], null];
        yield 'starts after the send date' => [['starttime' => self::at('2027-01-15 09:00:01')], [], LeftOutReason::NotPublished];
        yield 'starts at the send date' => [['starttime' => self::at('2027-01-15 09:00')], [], null];
        yield 'stopped before the send date' => [['endtime' => self::at('2027-01-15 08:59')], [], LeftOutReason::NotPublished];
        yield 'group' => [['fe_group' => '3'], [], LeftOutReason::AccessRestricted];
        yield 'any login' => [['fe_group' => '-2'], [], LeftOutReason::AccessRestricted];
        yield 'hidden at login' => [['fe_group' => '-1'], [], null];
        yield 'group above, for subpages too' => [[], ['fe_group' => '3', 'extendToSubpages' => 1], LeftOutReason::AccessRestricted];
        yield 'group above, not for subpages' => [[], ['fe_group' => '3'], null];
        yield 'a folder' => [['doktype' => 254], [], LeftOutReason::NotAContentPage];
        yield 'not in the default language' => [['l18n_cfg' => 1], [], LeftOutReason::NoTranslation];
        yield 'of another site' => [['pid' => 900], [], LeftOutReason::NoPublicUrl];
    }

    /**
     * @param array<string, mixed> $page
     * @param array<string, mixed> $parent
     */
    #[Test]
    #[DataProvider('rules')]
    public function aPageIsIncludedOrLeftOutWithItsReason(array $page, array $parent, ?LeftOutReason $reason): void
    {
        $this->page(900, ['pid' => 0]);
        $this->page(20, $parent);
        $this->page(21, ['pid' => 20, ...$page]);

        $result = $this->collect($this->createIssue(), new SourceSelection('pages', SourceMode::Fixed, [21]));

        self::assertSame([21 => $reason?->value], self::reasons($result));
    }

    #[Test]
    public function thePageTypesOfTheSettingCount(): void
    {
        $this->writeSite(['newsletter' => ['sources' => ['pageDoktypes' => ['1', '137']]]]);
        $this->page(21, ['doktype' => 137]);

        self::assertSame([21], self::uids($this->collect($this->createIssue(), new SourceSelection('pages', SourceMode::Fixed, [21]))->included));
    }

    #[Test]
    public function aTranslationIsNeededAndUsed(): void
    {
        $this->page(21);
        $this->page(22);
        $this->page(23);
        $this->page(121, ['title' => 'Seite 21', 'slug' => '/seite-21', 'abstract' => '', 'description' => 'Über 21', 'sys_language_uid' => 1, 'l10n_parent' => 21]);
        $this->page(122, ['hidden' => 1, 'sys_language_uid' => 1, 'l10n_parent' => 22]);
        $issue = $this->createIssue(['sys_language_uid' => 1]);

        $result = $this->collect($issue, new SourceSelection('pages', SourceMode::Fixed, [21, 22, 23]));

        self::assertSame([21 => null, 22 => 'no_translation', 23 => 'no_translation'], self::reasons($result));
        $page = $result->included[0];
        self::assertSame('Seite 21', $page->title);
        self::assertSame('Über 21', $page->text);
        self::assertSame(TextSource::Description, $page->textSource);
        self::assertSame('https://newsletter.example/de/seite-21', $page->url);
    }

    #[Test]
    public function aPageWithoutAnHttpsAddressIsLeftOut(): void
    {
        $this->writeSite([], 'http://newsletter.example/');
        $this->page(21);

        self::assertSame([21 => 'no_public_url'], self::reasons($this->collect($this->createIssue(), new SourceSelection('pages', SourceMode::Fixed, [21]))));
    }

    #[Test]
    public function noIndexIsIncludedWithAWarning(): void
    {
        $this->page(21, ['no_index' => 1]);

        $page = $this->collect($this->createIssue(), new SourceSelection('pages', SourceMode::Fixed, [21]))->included[0];

        self::assertTrue($page->noIndex);
        self::assertSame('https://newsletter.example/page-21', $page->url);
        self::assertSame('About 21', $page->text);
        self::assertSame(TextSource::Abstract, $page->textSource);
        self::assertSame('fixed', $page->origin);
    }

    #[Test]
    public function workspaceRecordsAreNotFoundAtAll(): void
    {
        $this->page(21, ['title' => 'Live']);
        $this->page(22, ['t3ver_wsid' => 1, 't3ver_state' => 1]);
        $this->page(23, ['t3ver_wsid' => 1, 't3ver_oid' => 21, 'title' => 'Draft']);

        $result = $this->collect($this->createIssue(), new SourceSelection('pages', SourceMode::Fixed, [21, 22, 23]), new SourceSelection('pages', SourceMode::Container, [1], 1));

        self::assertNotContains(22, array_keys(self::reasons($result)));
        self::assertNotContains(23, array_keys(self::reasons($result)));
        self::assertSame('Live', $result->included[0]->title);
    }

    #[Test]
    public function aNodeGivesItsSubpagesInTreeOrderAndNotItself(): void
    {
        $this->page(20);
        $this->page(21, ['pid' => 20, 'sorting' => 20]);
        $this->page(22, ['pid' => 20, 'sorting' => 10]);
        $this->page(31, ['pid' => 22]);
        $this->page(41, ['pid' => 31]);
        $this->page(24, ['pid' => 20, 'deleted' => 1]);
        $issue = $this->createIssue();

        $one = $this->collect($issue, new SourceSelection('pages', SourceMode::Container, [20], 1));
        $two = $this->collect($issue, new SourceSelection('pages', SourceMode::Container, [20], 2));

        self::assertSame([22, 21], self::uids($one->included));
        self::assertSame([22, 31, 21], self::uids($two->included));
        self::assertSame([], $two->leftOut);
        self::assertSame('node:20', $two->included[1]->origin);
    }

    #[Test]
    public function theAgeCountsFromTheIssueDateInWholeDays(): void
    {
        $this->page(20);
        // 30 days before 15 January 2027 is 16 December 2026.
        $this->page(21, ['pid' => 20, 'crdate' => self::at('2026-12-16 00:00')]);
        $this->page(22, ['pid' => 20, 'crdate' => self::at('2026-12-15 23:59:59')]);
        $this->page(23, ['pid' => 20, 'crdate' => self::at('2020-01-01'), 'lastUpdated' => self::at('2027-01-02')]);
        $this->page(24, ['pid' => 20, 'crdate' => self::at('2027-01-02'), 'lastUpdated' => self::at('2020-01-01')]);
        $issue = $this->createIssue();

        $newer = $this->collect($issue, new SourceSelection('pages', SourceMode::Container, [20], 1, 30));
        $older = $this->collect($issue, new SourceSelection('pages', SourceMode::Container, [20], 1, 30, AgeDirection::Older));
        $fixed = $this->collect($issue, new SourceSelection('pages', SourceMode::Fixed, [22], 1, 30));

        self::assertSame([21, 23], self::uids($newer->included));
        self::assertSame([22, 24], self::uids($older->included));
        self::assertSame([22], self::uids($fixed->included), 'a page picked by hand has no age filter');
        self::assertSame('2027-01-02', $newer->included[1]->date?->format('Y-m-d'));
    }

    #[Test]
    public function theImageOfTheTranslationComesFirst(): void
    {
        $this->page(21);
        $this->page(22);
        $this->page(121, ['sys_language_uid' => 1, 'l10n_parent' => 21]);
        $this->page(122, ['sys_language_uid' => 1, 'l10n_parent' => 22]);
        foreach ([1 => 2, 2 => 2, 3 => 5] as $uid => $type) {
            $this->insert('sys_file', $uid, ['type' => $type, 'identifier' => '/' . $uid, 'name' => (string)$uid]);
        }
        $this->insert('sys_file_reference', 1, ['uid_local' => 3, 'uid_foreign' => 21, 'tablenames' => 'pages', 'fieldname' => 'media', 'sorting_foreign' => 1]);
        $this->insert('sys_file_reference', 2, ['uid_local' => 1, 'uid_foreign' => 21, 'tablenames' => 'pages', 'fieldname' => 'media', 'sorting_foreign' => 2]);
        $this->insert('sys_file_reference', 3, ['uid_local' => 2, 'uid_foreign' => 121, 'tablenames' => 'pages', 'fieldname' => 'media']);
        $this->insert('sys_file_reference', 4, ['uid_local' => 1, 'uid_foreign' => 22, 'tablenames' => 'pages', 'fieldname' => 'media']);
        $selection = new SourceSelection('pages', SourceMode::Fixed, [21, 22]);
        $images = static fn(Candidate $candidate): int => $candidate->imageFileUid;

        self::assertSame([1, 1], array_map($images, $this->collect($this->createIssue(), $selection)->included));
        self::assertSame([2, 1], array_map($images, $this->collect($this->createIssue(['sys_language_uid' => 1]), $selection)->included));
    }
}
