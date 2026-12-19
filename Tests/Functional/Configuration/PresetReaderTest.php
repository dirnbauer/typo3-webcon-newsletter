<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Configuration;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\ServerRequest;
use Webconsulting\WebconNewsletter\Configuration\PresetReader;
use Webconsulting\WebconNewsletter\Domain\Enum\AgeDirection;
use Webconsulting\WebconNewsletter\Domain\Enum\SourceMode;
use Webconsulting\WebconNewsletter\Tests\Functional\NewsletterTestCase;

/** The backend evaluates the TypoScript of a site: from its set and from a template record. */
final class PresetReaderTest extends NewsletterTestCase
{
    protected array $testExtensionsToLoad = [
        __DIR__ . '/../../..',
        __DIR__ . '/../Fixtures/Extensions/newsletter_fixtures',
        __DIR__ . '/../Fixtures/Extensions/newsletter_presets',
    ];

    protected array $siteSets = ['webconsulting/webcon-newsletter', 'webconsulting/newsletter-fixtures', 'webconsulting/newsletter-presets'];

    #[Test]
    public function theThreeExamplePresetsAreReadFromASet(): void
    {
        // What the editor has open does not matter.
        $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest('https://newsletter.example/typo3/module/content/newsletter/issues'))->withQueryParams(['id' => 4]);

        $presets = $this->get(PresetReader::class)->forSite($this->site());

        self::assertSame(['latestArticles', 'pressAndProduct', 'evergreen'], array_column($presets, 'key'));
        [$latest, $press, $evergreen] = $presets;
        self::assertSame('Articles of the last 30 days', $latest->label);
        self::assertSame('pages', $latest->selection->source);
        self::assertSame(SourceMode::Container, $latest->selection->mode);
        self::assertSame([512], $latest->selection->uids);
        self::assertSame(2, $latest->selection->depth);
        self::assertSame(30, $latest->selection->ageDays);
        self::assertSame(AgeDirection::Newer, $latest->selection->direction);
        self::assertSame([640, 641], $press->selection->uids);
        self::assertSame(['categories' => '5,6'], $press->selection->options);
        self::assertSame(SourceMode::Fixed, $evergreen->selection->mode);
        self::assertNull($evergreen->selection->ageDays);
    }

    #[Test]
    public function aTemplateRecordAndASiteSettingTakePart(): void
    {
        $this->getConnectionPool()->getConnectionForTable('sys_template')->insert('sys_template', [
            'pid' => 1,
            'title' => 'Root',
            'root' => 1,
            'clear' => 0,
            'config' => 'plugin.tx_webconnewsletter.settings.presets.evergreen.uids = {$newsletter.storagePid}',
        ]);
        $this->writeSite(['newsletter' => ['storagePid' => 2]]);

        $presets = $this->get(PresetReader::class)->forSite($this->site());

        self::assertSame([2], $presets[2]->selection->uids);
    }

    #[Test]
    public function aSiteWithoutPresetsHasNone(): void
    {
        $this->siteSets = ['webconsulting/webcon-newsletter'];
        $this->writeSite([]);

        self::assertSame([], $this->get(PresetReader::class)->forSite($this->site()));
    }
}
