<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit\Email;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconNewsletter\Email\RichText;
use Webconsulting\WebconNewsletter\Email\TagEscaper;

final class RichTextTest extends TestCase
{
    #[Test]
    public function keepsTheAllowedElementsAndStylesThemInline(): void
    {
        $link = static fn(string $url): string => str_starts_with($url, 'https://') ? $url . '?utm=1' : '';
        $html = RichText::toHtml(
            '<h2>Head</h2><p class="x">One <b>bold</b> <i>it</i> <span style="color:red">span</span><br>line</p><ul><li>a</li><li><a href="https://a.example/" target="_blank">b</a></li><li> </li></ul><ol><li>c</li></ol>tail <a href="ftp://x">no</a>',
            $link,
            ' style="color:#123456"',
        );
        self::assertSame(
            '<p style="margin:0 0 16px">Head</p>'
            . '<p style="margin:0 0 16px">One <strong>bold</strong> <em>it</em> span<br>line</p>'
            . '<ul style="margin:0 0 16px;padding:0 0 0 24px"><li style="margin:0 0 6px">a</li><li style="margin:0 0 6px"><a href="https://a.example/?utm=1" style="color:#123456">b</a></li></ul>'
            . '<ol style="margin:0 0 16px;padding:0 0 0 24px"><li style="margin:0 0 6px">c</li></ol>'
            . '<p style="margin:0">tail no</p>',
            $html,
        );
    }

    #[Test]
    public function plainTextBecomesAParagraphAndUmlautsSurvive(): void
    {
        self::assertSame('<p style="margin:0">Grüße &amp; „mehr“ &lt;3</p>', RichText::toHtml('Grüße &amp; „mehr“ &lt;3', static fn(string $url): string => $url, ''));
        self::assertSame('', RichText::toHtml('  ', static fn(string $url): string => $url, ''));
        self::assertSame('', RichText::toHtml('<p> </p><script>x</script>', static fn(string $url): string => $url, ''));
    }

    #[Test]
    public function theTextFormNamesLinksAndNumbersLists(): void
    {
        $text = RichText::toText('<p>One <a href="https://a.example/">link</a>, mail <a href="mailto:a@example.org">a@example.org</a></p><ol><li>x</li><li>y</li></ol><ul><li>z {{ t }}</li></ul>', static fn(string $url): string => $url);
        self::assertSame("One link (https://a.example/), mail a@example.org\n\n1. x\n2. y\n\n- z {\u{2060}{\u{2060} t }\u{2060}}\u{2060}", TagEscaper::releaseText($text));
    }
}
