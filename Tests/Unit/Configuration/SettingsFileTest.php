<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit\Configuration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconNewsletter\Configuration\SettingsFile;

final class SettingsFileTest extends TestCase
{
    private const string FILE = <<<'YAML'
        # The theme.
        desiderio.shadcn.preset: lagoon

        # The newsletter: folder "Newsletter".
        newsletter.storagePid: 12
        newsletter.brevo.defaultListIds:
          - '3'
          - '4'
        # Written by the legal department.
        newsletter.design.footerNote: |
          First line

          Third line
        # Other things.
        news.pages.detail: 992

        YAML;

    #[Test]
    public function onlyTheLinesOfTheChangedKeysChange(): void
    {
        $patched = SettingsFile::patch(self::FILE, [
            'newsletter.storagePid' => ['value' => 14, 'default' => false],
            'newsletter.brevo.defaultListIds' => ['value' => ['7'], 'default' => false],
            'newsletter.design.footerNote' => ['value' => "Über uns:\n\"neu\" # kein Kommentar", 'default' => false],
        ]);

        self::assertSame(<<<'YAML'
            # The theme.
            desiderio.shadcn.preset: lagoon

            # The newsletter: folder "Newsletter".
            newsletter.storagePid: 14
            newsletter.brevo.defaultListIds: ['7']
            # Written by the legal department.
            newsletter.design.footerNote: "Über uns:\n\"neu\" # kein Kommentar"
            # Other things.
            news.pages.detail: 992

            YAML, $patched);
    }

    #[Test]
    public function aNewKeyGoesAfterTheLastOneOfTheNewsletter(): void
    {
        $patched = (string)SettingsFile::patch(self::FILE, ['newsletter.brevo.senderId' => ['value' => 5, 'default' => false]]);

        self::assertStringContainsString("  Third line\nnewsletter.brevo.senderId: 5\n# Other things.\n", $patched);
    }

    #[Test]
    public function aDefaultIsRemovedWithItsWholeValue(): void
    {
        $patched = (string)SettingsFile::patch(self::FILE, ['newsletter.design.footerNote' => ['value' => '', 'default' => true]]);

        self::assertStringNotContainsString('Third line', $patched);
        self::assertStringContainsString("# Written by the legal department.\n# Other things.\n", $patched);
    }

    #[Test]
    public function aDefaultIsWrittenWhenAnImportedFileMaySayOtherwise(): void
    {
        $file = "imports:\n  - { resource: 'base.yaml' }\nnewsletter.storagePid: 12\n";

        self::assertSame(
            "imports:\n  - { resource: 'base.yaml' }\nnewsletter.storagePid: 0\n",
            SettingsFile::patch($file, ['newsletter.storagePid' => ['value' => 0, 'default' => true]]),
        );
    }

    #[Test]
    public function anEmptyFileGetsTheKey(): void
    {
        self::assertSame("newsletter.transport: brevo\n", SettingsFile::patch('', ['newsletter.transport' => ['value' => 'brevo', 'default' => false]]));
    }

    #[Test]
    public function aTreeIsLeftToTheCore(): void
    {
        self::assertNull(SettingsFile::patch("newsletter:\n  storagePid: 12\n", ['newsletter.storagePid' => ['value' => 14, 'default' => false]]));
    }

    #[Test]
    public function aBrokenFileIsLeftAlone(): void
    {
        self::assertNull(SettingsFile::patch("a: [\n", ['newsletter.storagePid' => ['value' => 14, 'default' => false]]));
    }
}
