<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit\Ai;

use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconNewsletter\Ai\ImageGenerator;
use Webconsulting\WebconNewsletter\Ai\NewsletterImage;
use Webconsulting\WebconNewsletter\Domain\Dto\SourceText;

final class NewsletterImageTest extends TestCase
{
    #[Test]
    public function thePromptContainsBoundedArticleDataAndReservesSpaceForTheMark(): void
    {
        $prompt = ImageGenerator::prompt(new SourceText('Bücher', str_repeat('ä', 1200) . 'omitted'));
        self::assertStringContainsString('Bücher', $prompt);
        self::assertStringContainsString('2:1', $prompt);
        self::assertStringContainsString('lower right', $prompt);
        self::assertStringNotContainsString('omitted', $prompt);
    }

    #[Test]
    #[RequiresPhpExtension('gd')]
    public function aSquareSourceIsCentreCroppedThenMarkedOnlyAtBottomRight(): void
    {
        $source = imagecreatetruecolor(800, 800);
        self::assertNotFalse($source);
        imagefilledrectangle($source, 0, 200, 799, 599, 0xffffff);
        ob_start();
        imagepng($source);
        $jpeg = NewsletterImage::jpeg((string)ob_get_clean());
        $card = imagecreatefromstring($jpeg);
        self::assertNotFalse($card);
        self::assertSame([1100, 550], [imagesx($card), imagesy($card)]);
        foreach ([[10, 10], [1080, 10], [10, 525], [1095, 545]] as [$x, $y]) {
            self::assertGreaterThan(240, imagecolorat($card, $x, $y) & 255);
        }
        self::assertLessThan(32, imagecolorat($card, 870, 510) & 255);
    }

    #[Test]
    public function invalidDataCannotBePublished(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        NewsletterImage::jpeg('<svg/>');
    }
}
