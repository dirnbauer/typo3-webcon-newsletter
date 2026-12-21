<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Source;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Webconsulting\WebconNewsletter\Domain\Dto\SourceSelection;
use Webconsulting\WebconNewsletter\Domain\Enum\AgeDirection;
use Webconsulting\WebconNewsletter\Domain\Enum\LeftOutReason;
use Webconsulting\WebconNewsletter\Domain\Enum\SourceMode;
use Webconsulting\WebconNewsletter\Domain\Enum\TextSource;

final class NewsSourceTest extends SourceTestCase
{
    protected array $testExtensionsToLoad = [
        'georgringer/news',
        __DIR__ . '/../../..',
        __DIR__ . '/../Fixtures/Extensions/newsletter_fixtures',
    ];

    protected array $siteSettings = ['newsletter' => ['sources' => ['newsDetailPid' => 50]]];

    protected function setUp(): void
    {
        $this->coreExtensionsToLoad[] = 'install';
        parent::setUp();
        $this->page(50, ['title' => 'News', 'slug' => '/news']);
        $this->page(150, ['title' => 'Neues', 'slug' => '/neues', 'sys_language_uid' => 1, 'l10n_parent' => 50]);
        $this->page(60, ['doktype' => 254]);
        $this->page(61, ['doktype' => 254, 'pid' => 60]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, LeftOutReason|null}>
     */
    public static function rules(): iterable
    {
        yield 'a public record' => [[], null];
        yield 'hidden' => [['hidden' => 1], LeftOutReason::Hidden];
        yield 'deleted' => [['deleted' => 1], LeftOutReason::Hidden];
        yield 'starts later' => [['starttime' => self::at('2027-01-16')], LeftOutReason::NotPublished];
        yield 'stopped before' => [['endtime' => self::at('2027-01-14')], LeftOutReason::NotPublished];
        yield 'group' => [['fe_group' => '1,2'], LeftOutReason::AccessRestricted];
        yield 'another language' => [['sys_language_uid' => 1], LeftOutReason::NoTranslation];
        yield 'all languages' => [['sys_language_uid' => -1], null];
        yield 'external without https' => [['type' => '2', 'externalurl' => 'http://example.org/'], LeftOutReason::NoPublicUrl];
        yield 'internal page that is gone' => [['type' => '1', 'internalurl' => 't3://page?uid=999'], LeftOutReason::NoPublicUrl];
    }

    /**
     * @param array<string, mixed> $news
     */
    #[Test]
    #[DataProvider('rules')]
    public function aRecordIsIncludedOrLeftOutWithItsReason(array $news, ?LeftOutReason $reason): void
    {
        $this->news(1, $news);

        self::assertSame([1 => $reason?->value], self::reasons($this->collect($this->createIssue(), new SourceSelection('news', SourceMode::Fixed, [1]))));
    }

    #[Test]
    public function inAnotherLanguageTheTranslationOrAnOwnRecordCounts(): void
    {
        $this->news(1);
        $this->news(2, ['sys_language_uid' => 1, 'l10n_parent' => 1, 'title' => 'Nachricht 1', 'teaser' => '', 'bodytext' => '<p>Ein <b>Text</b></p><p>zwei</p>']);
        $this->news(3);
        $this->news(4, ['sys_language_uid' => 1, 'title' => 'Nur Deutsch']);
        $this->news(5, ['sys_language_uid' => -1]);
        $this->news(6, ['t3ver_wsid' => 1, 't3ver_state' => 1]);

        $result = $this->collect($this->createIssue(['sys_language_uid' => 1]), new SourceSelection('news', SourceMode::Container, [60], 0));

        self::assertSame([5 => null, 4 => null, 1 => null, 3 => 'no_translation'], self::reasons($result));
        $news = $result->included[2];
        self::assertSame('Nachricht 1', $news->title);
        self::assertSame('Ein Text zwei', $news->text);
        self::assertSame(TextSource::Excerpt, $news->textSource);
        self::assertStringStartsWith('https://newsletter.example/de/neues?', $news->url);
        self::assertStringContainsString('tx_news_pi1%5Bnews%5D=1', $news->url);
        self::assertStringContainsString('cHash=', $news->url);
    }

    #[Test]
    public function theOtherTypesLinkWhereTheRecordPoints(): void
    {
        $this->page(21);
        $this->news(1, ['type' => '1', 'internalurl' => 't3://page?uid=21']);
        $this->news(2, ['type' => '2', 'externalurl' => 'https://example.org/story']);

        $included = $this->collect($this->createIssue(), new SourceSelection('news', SourceMode::Fixed, [1, 2]))->included;

        self::assertSame(['https://newsletter.example/page-21', 'https://example.org/story'], array_column($included, 'url'));
    }

    #[Test]
    public function withoutADetailPageARecordIsLeftOut(): void
    {
        $this->writeSite([]);
        $this->news(1);

        self::assertSame([1 => 'no_detail_page'], self::reasons($this->collect($this->createIssue(), new SourceSelection('news', SourceMode::Fixed, [1]))));
    }

    #[Test]
    public function foldersWithAndWithoutSubfoldersAndTheAge(): void
    {
        $this->news(1, ['datetime' => self::at('2026-12-15 00:00')]);
        $this->news(2, ['datetime' => self::at('2026-12-14 23:59')]);
        $this->news(3, ['pid' => 61, 'datetime' => self::at('2027-01-05')]);
        $issue = $this->createIssue();

        $flat = $this->collect($issue, new SourceSelection('news', SourceMode::Container, [60], 0));
        $newer = $this->collect($issue, new SourceSelection('news', SourceMode::Container, [60], 1, 31));
        $older = $this->collect($issue, new SourceSelection('news', SourceMode::Container, [60], 1, 31, AgeDirection::Older));

        self::assertSame([1, 2], self::uids($flat->included));
        self::assertSame([3, 1], self::uids($newer->included));
        self::assertSame([2], self::uids($older->included));
        self::assertSame('folder:60', $flat->included[0]->origin);
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function news(int $uid, array $fields = []): void
    {
        $this->insert('tx_news_domain_model_news', $uid, ['pid' => 60, 'title' => 'News ' . $uid, 'teaser' => 'Teaser ' . $uid, 'datetime' => self::at('2027-01-10') + $uid, 'type' => '0', ...$fields]);
    }
}
