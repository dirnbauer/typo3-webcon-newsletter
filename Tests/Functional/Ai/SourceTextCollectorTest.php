<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Ai;

use PHPUnit\Framework\Attributes\Test;
use Webconsulting\WebconNewsletter\Ai\SourceTextCollector;
use Webconsulting\WebconNewsletter\Domain\Dto\SourceText;
use Webconsulting\WebconNewsletter\Domain\Model\IssueItem;
use Webconsulting\WebconNewsletter\Tests\Functional\Source\SourceTestCase;

/** Only what a visitor can read today is collected. */
final class SourceTextCollectorTest extends SourceTestCase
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
        $this->page(20, ['title' => 'Our year', 'abstract' => 'Abstract', 'description' => 'Description']);
    }

    #[Test]
    public function theTextsOfThePageInItsOrder(): void
    {
        $this->element(1, ['sorting' => 2, 'header' => 'Second', 'bodytext' => '<p>Two<br>lines &amp; more</p>']);
        $this->element(2, ['sorting' => 1, 'header' => 'First', 'bodytext' => '']);
        $this->element(3, ['sorting' => 3, 'header' => 'Not shown', 'header_layout' => '100', 'bodytext' => 'Third', 'sys_language_uid' => -1]);

        $text = $this->read('pages', 20);

        self::assertSame('Our year', $text?->title);
        self::assertSame("Abstract\nDescription\nFirst\nSecond\nTwo lines & more\nThird", $text->body);
    }

    #[Test]
    public function whatVisitorsDoNotSeeIsLeftOut(): void
    {
        $this->element(1, ['bodytext' => 'shown']);
        $secrets = [
            ['hidden' => 1],
            ['deleted' => 1],
            ['starttime' => time() + 3600],
            ['endtime' => time() - 3600],
            ['fe_group' => '-2'],
            ['fe_group' => '3'],
            ['colPos' => 99],
            ['CType' => 'html'],
            ['sys_language_uid' => 1],
            ['t3ver_wsid' => 1, 't3ver_state' => 1],
        ];
        foreach ($secrets as $index => $fields) {
            $this->element(10 + $index, ['header' => 'secret', 'bodytext' => 'secret', ...$fields]);
        }

        self::assertSame("Abstract\nDescription\nshown", $this->read('pages', 20)?->body);
    }

    #[Test]
    public function aTranslationGoesWithItsOriginal(): void
    {
        $this->page(21, ['pid' => 1, 'sys_language_uid' => 1, 'l10n_parent' => 20, 'title' => 'Unser Jahr', 'slug' => '/unser-jahr', 'abstract' => 'Kurz', 'description' => '']);
        $this->element(1, ['bodytext' => 'English']);
        $this->element(2, ['bodytext' => 'Deutsch', 'sys_language_uid' => 1, 'l18n_parent' => 1]);
        $this->element(3, ['bodytext' => 'secret', 'hidden' => 1]);
        $this->element(4, ['bodytext' => 'secret', 'sys_language_uid' => 1, 'l18n_parent' => 3]);

        $text = $this->read('pages', 20, 1);

        self::assertSame('Unser Jahr', $text?->title);
        self::assertSame("Kurz\nDeutsch", $text->body);
    }

    #[Test]
    public function aPageThatIsHiddenGivesNothing(): void
    {
        $this->page(22, ['hidden' => 1]);

        self::assertNull($this->read('pages', 22));
        self::assertNull($this->read('pages', 99));
    }

    #[Test]
    public function aNewsRecord(): void
    {
        $this->insert('tx_news_domain_model_news', 1, ['pid' => 60, 'title' => 'News', 'teaser' => 'Teaser', 'bodytext' => '<p>Text</p>', 'datetime' => time(), 'type' => '0']);

        self::assertSame("Teaser\nText", $this->read('tx_news_domain_model_news', 1)?->body);
    }

    #[Test]
    public function longTextsAreCut(): void
    {
        $this->element(1, ['bodytext' => str_repeat('Wört ', 2000)]);
        $this->element(2, ['bodytext' => 'End', 'sorting' => 9]);

        $body = (string)$this->read('pages', 20)?->body;

        self::assertSame(6000, mb_strlen($body));
        self::assertStringNotContainsString('End', $body);
    }

    private function read(string $table, int $uid, int $language = 0): ?SourceText
    {
        $collector = $this->get(SourceTextCollector::class);

        return $collector->collect(
            IssueItem::fromRow(['source' => $table === 'pages' ? 'pages' : 'news', 'record_table' => $table, 'record_uid' => $uid]),
            $collector->context($this->createIssue(['sys_language_uid' => $language])),
        );
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function element(int $uid, array $fields): void
    {
        $this->insert('tt_content', $uid, ['pid' => 20, 'CType' => 'text', 'colPos' => 0, 'sorting' => $uid, ...$fields]);
    }
}
