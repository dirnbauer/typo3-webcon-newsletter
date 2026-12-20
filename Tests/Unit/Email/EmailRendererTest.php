<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit\Email;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\EmailItem;
use Webconsulting\WebconNewsletter\Domain\Enum\ColorScheme;
use Webconsulting\WebconNewsletter\Email\TagEscaper;
use Webconsulting\WebconNewsletter\Email\TokenRepository;
use Webconsulting\WebconNewsletter\Event\BeforeIssueRenderedEvent;

final class EmailRendererTest extends TestCase
{
    private const string UTM = 'utm_source=newsletter&amp;utm_medium=email&amp;utm_campaign=2027-01-lab-brief-jaenner-2027';

    /**
     * @return iterable<string, array{string}>
     */
    public static function presets(): iterable
    {
        foreach (new TokenRepository()->presets() as $preset) {
            yield $preset => [$preset];
        }
    }

    #[Test]
    public function standaloneTestsUsePublicLinksAndOmitSubscriptionActionsInBothParts(): void
    {
        $document = EmailFixture::withItems(EmailFixture::document(logo: false, preferencesFormId: 'form'), [
            new EmailItem('Seite', 'Text', EmailFixture::BASE . 'de/item', 'pages', 0),
            new EmailItem('Blog', 'Text', 'https://third.example/news', 'pages', 0),
        ]);
        $renderer = EmailFixture::renderer();
        $test = $renderer->testMessage($document, 'https://public.example');
        foreach ([$test->getHtmlBody(), $test->getTextBody()] as $body) {
            self::assertIsString($body);
            self::assertStringContainsString('https://public.example/de/item', $body);
            self::assertStringContainsString('https://third.example/news', $body);
            self::assertStringNotContainsString(EmailFixture::BASE, $body);
            self::assertStringContainsString('Dies ist eine Testmail', $body);
            foreach (TagEscaper::ALLOWED as $tag) {
                self::assertStringNotContainsString($tag, $body);
            }
        }
        self::assertStringContainsString(TagEscaper::UNSUBSCRIBE, $renderer->render($document)->html);
    }

    #[Test]
    public function theAiDisclosureIsTranslatedAndOnlyOnTheGeneratedImage(): void
    {
        $document = EmailFixture::withItems(EmailFixture::document(), [
            new EmailItem('Seite', 'Text', EmailFixture::BASE . 'de/a', 'pages', 1),
            new EmailItem('Blog', 'Text', EmailFixture::BASE . 'de/b', 'pages', 2, aiImageAlt: 'Buch & "Stift"'),
        ]);
        $html = EmailFixture::renderer()->render($document)->html;

        self::assertStringContainsString('alt="Foto: Seite"', $html);
        self::assertStringContainsString('alt="KI-generiertes Bild. Buch &amp; &quot;Stift&quot;"', $html);
        self::assertSame(1, substr_count($html, 'KI-generiertes Bild.'));
    }

    #[Test]
    #[DataProvider('presets')]
    public function twelveItemsStayFarBelowTheSizeGmailClipsAt(string $preset): void
    {
        $mail = EmailFixture::renderer()->render(EmailFixture::document($preset, 12));
        self::assertLessThan(60 * 1024, $mail->bytes());
        self::assertSame(12, substr_count($mail->html, '<h2'));
        self::assertStringNotContainsString('var(', $mail->html);
        self::assertStringNotContainsString('oklch(', $mail->html);
        self::assertStringNotContainsString('color-mix(', $mail->html);
        foreach (explode("\n", $mail->html) as $line) {
            self::assertLessThan(998, strlen($line), 'A mail server may refuse longer lines.');
        }
    }

    #[Test]
    #[DataProvider('presets')]
    public function matchesTheSnapshot(string $preset): void
    {
        $mail = EmailFixture::renderer()->render(EmailFixture::document($preset, 3));
        $file = __DIR__ . '/../../Fixtures/Email/Snapshots/' . $preset . '.html';
        // After a wanted change: UPDATE_SNAPSHOTS=1 vendor/bin/phpunit …, then look at the pictures again.
        if (getenv('UPDATE_SNAPSHOTS') === '1') {
            file_put_contents($file, $mail->html);
        }
        self::assertStringEqualsFile($file, $mail->html);
        self::assertSame([], self::htmlErrors($mail->html));
    }

    #[Test]
    public function theSameDocumentGivesTheSameBytes(): void
    {
        $first = EmailFixture::renderer()->render(EmailFixture::document('marine', 5));
        $second = EmailFixture::renderer()->render(EmailFixture::document('marine', 5));
        self::assertSame($first->hash(), $second->hash());
        self::assertSame($first->text, $second->text);
    }

    #[Test]
    public function everyClassIsDefinedInTheStyleBlock(): void
    {
        $html = EmailFixture::renderer()->render(EmailFixture::document('aurora', 12))->html;
        self::assertSame(1, preg_match('#<!\[endif\]--><style>(.*?)</style>#s', $html, $style));
        preg_match_all('/ class="([^"]*)"/', $html, $matches);
        $used = array_unique(array_merge(...array_map(static fn(string $value): array => explode(' ', $value), $matches[1])));
        self::assertNotSame([], $used);
        foreach ($used as $class) {
            self::assertStringContainsString('.' . $class . '{', ($style[1] ?? ''), 'Class ' . $class . ' is used and not defined.');
        }
    }

    #[Test]
    public function lightOnlyCarriesNoDarkRulesAndNoColourClasses(): void
    {
        $html = EmailFixture::renderer()->render(EmailFixture::document('aurora', 12, ColorScheme::LightOnly))->html;
        self::assertStringNotContainsString('prefers-color-scheme', $html);
        self::assertStringNotContainsString('data-ogs', $html);
        self::assertStringNotContainsString('logo-dark', $html);
        self::assertStringContainsString('<meta name="color-scheme" content="light only">', $html);
        self::assertSame(1, preg_match('#<!\[endif\]--><style>(.*?)</style>#s', $html, $style));
        self::assertStringNotContainsString(new TokenRepository()->forPreset('aurora')['dark']['primary'], $html);
        preg_match_all('/ class="([^"]*)"/', $html, $matches);
        foreach (array_unique(array_merge(...array_map(static fn(string $value): array => explode(' ', $value), $matches[1]))) as $class) {
            self::assertStringContainsString('.' . $class . '{', ($style[1] ?? ''));
        }

        $both = EmailFixture::renderer()->render(EmailFixture::document('aurora', 12))->html;
        self::assertStringContainsString('@media (prefers-color-scheme:dark)', $both);
        self::assertStringContainsString('[data-ogsc] .em-fg{', $both);
        self::assertStringContainsString('logo-dark.png', $both);
    }

    #[Test]
    public function noUrlIsRelative(): void
    {
        $html = EmailFixture::renderer()->render(EmailFixture::document('b0', 12))->html;
        preg_match_all('/ (?:href|src)="([^"]*)"/', $html, $matches);
        self::assertGreaterThan(20, count($matches[1]));
        foreach ($matches[1] as $url) {
            self::assertTrue(
                str_starts_with($url, 'https://') || str_starts_with($url, 'mailto:') || in_array($url, TagEscaper::ALLOWED, true),
                'Not absolute: ' . $url,
            );
        }
    }

    #[Test]
    public function theUnsubscribeTagIsAVisibleLinkInTheFooterAndInTheText(): void
    {
        $mail = EmailFixture::renderer()->render(EmailFixture::document('b0', 5));
        self::assertSame(1, preg_match('#<a href="\{\{ unsubscribe \}\}"[^>]*style="([^"]*)"[^>]*>([^<]+)</a>#', $mail->html, $link));
        self::assertSame('Newsletter abbestellen', $link[2] ?? '');
        self::assertStringContainsString('text-decoration:underline', $link[1] ?? '');
        // After the last item: in the footer.
        self::assertGreaterThan(strrpos($mail->html, '<h2'), strpos($mail->html, '{{ unsubscribe }}'));
        self::assertStringContainsString('Newsletter abbestellen: {{ unsubscribe }}', $mail->text);
        self::assertStringContainsString('<a href="{{ mirror }}"', $mail->html);
        self::assertStringContainsString('Webversion: {{ mirror }}', $mail->text);
    }

    #[Test]
    public function thePreferencesLinkNeedsTheFormItOpens(): void
    {
        $without = EmailFixture::renderer()->render(EmailFixture::document('b0', 1));
        self::assertStringNotContainsString('update_profile', $without->html . $without->text);

        $mail = EmailFixture::renderer()->render(EmailFixture::document('b0', 1, preferencesFormId: '0123456789abcdef01234567'));
        self::assertSame(1, preg_match('#<a href="\{\{ update_profile \}\}"[^>]*>([^<]+)</a>#', $mail->html, $link));
        self::assertSame('Einstellungen verwalten', $link[1] ?? '');
        self::assertGreaterThan(strpos($mail->html, '{{ unsubscribe }}'), strpos($mail->html, '{{ update_profile }}'));
        self::assertStringContainsString("Newsletter abbestellen: {{ unsubscribe }}\nEinstellungen verwalten: {{ update_profile }}", $mail->text);
        self::assertSame([], TagEscaper::foreignTags($mail->html));
    }

    #[Test]
    public function theFooterGroupsTheContactDetailsWithTheAddress(): void
    {
        $html = EmailFixture::renderer()->render(EmailFixture::document('b0', 2))->html;
        $positions = array_map(static fn(string $needle): int|false => strpos($html, $needle), [
            'Sie erhalten diese E-Mail, weil',
            '{{ unsubscribe }}',
            'Northstar Advisory Group GmbH</strong>',
            'Beispielgasse 12/3, 1010 Wien, Österreich',
            'E-Mail: office@example.org',
            'Registereintrag: Handelsgericht Wien, FN 000000 x',
            'UID: ATU00000000',
            'Vertreten durch: Mara Beispiel, Jonas Muster',
            'Medieninhaber und Herausgeber: Northstar Advisory Group GmbH, Wien',
            'Impressum und Offenlegung</a>',
            'Datenschutz</a>',
            'Webversion</a>',
            'erfundenes Unternehmen',
        ]);
        self::assertNotContains(false, $positions);
        $sorted = $positions;
        sort($sorted);
        self::assertSame($sorted, $positions);
    }

    #[Test]
    public function bracesOfAnEditorArriveAsTextAndNeverAsATag(): void
    {
        $document = EmailFixture::document('b0', 2);
        $document = EmailFixture::withItems($document, [
            new EmailItem('Titel {{ evil }}', 'Text {% if x %}ja{% endif %} und {{ unsubscribe }} und {# Kommentar #}', EmailFixture::BASE . 'de/a?x={{ contact.EMAIL }}', 'pages'),
            ...$document->items,
        ], '<p>Hallo {{ contact.FIRSTNAME }}, <a href="https://newsletter.example/de/{{ evil }}">hier {% x %}</a></p>');
        $mail = EmailFixture::renderer()->render($document);

        self::assertSame([], TagEscaper::foreignTags($mail->html));
        self::assertSame([], TagEscaper::foreignTags($mail->text));
        self::assertStringContainsString('Titel &#123;&#123; evil &#125;&#125;', $mail->html);
        self::assertStringContainsString('Hallo &#123;&#123; contact.FIRSTNAME &#125;&#125;', $mail->html);
        // The editor's "{{ unsubscribe }}" is text too: the one real tag is the footer's.
        self::assertSame(1, substr_count($mail->html, '{{ unsubscribe }}'));
        self::assertSame(1, substr_count($mail->text, '{{ unsubscribe }}'));
        self::assertStringContainsString('x=%7B%7B', $mail->html);
        // What a browser shows is what the editor typed.
        self::assertStringContainsString('Titel {{ evil }}', html_entity_decode(strip_tags($mail->html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    #[Test]
    public function markupInATextIsShownNotRun(): void
    {
        $document = EmailFixture::document('b0', 1);
        $document = EmailFixture::withItems($document, [new EmailItem('A <b>title</b>', 'Text <script>alert(1)</script> & more', EmailFixture::BASE . 'de/a', 'pages')], '<p onclick="x()">Hi<script>alert(1)</script><img src="https://newsletter.example/x.png"> <a href="javascript:alert(1)">bad</a> <a href="/relative">rel</a></p>');
        $html = EmailFixture::renderer()->render($document)->html;
        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('onclick', $html);
        self::assertStringNotContainsString('javascript:', $html);
        self::assertStringNotContainsString('/relative', $html);
        self::assertStringNotContainsString('x.png', $html);
        self::assertStringContainsString('A &lt;b&gt;title&lt;/b&gt;', $html);
        self::assertStringContainsString('Text &lt;script&gt;alert(1)&lt;/script&gt; &amp; more', $html);
    }

    #[Test]
    public function campaignParametersGoToOwnDomainsOnlyAndNameNoRecipient(): void
    {
        $document = EmailFixture::document('b0', 2);
        $document = EmailFixture::withItems($document, [
            ...$document->items,
            new EmailItem('Elsewhere', 'Text', 'https://other.example/page?a=1', 'pages'),
            new EmailItem('No link', 'Text', 'http://newsletter.example/insecure', 'pages'),
        ]);
        $html = EmailFixture::renderer()->render($document)->html;
        self::assertStringContainsString('href="https://newsletter.example/de/beitraege/farbwelten?' . self::UTM . '"', $html);
        self::assertStringContainsString('href="https://newsletter.example/de/impressum?' . self::UTM . '"', $html);
        self::assertStringContainsString('href="https://other.example/page?a=1"', $html);
        self::assertStringNotContainsString('http://newsletter.example/insecure', $html);
        self::assertStringNotContainsString('utm_content', $html);
        self::assertStringNotContainsString('utm_term', $html);
        // The images are not links to pages: no parameters.
        self::assertStringContainsString('src="https://newsletter.example/fileadmin/_processed_/item-1.jpg"', $html);
    }

    #[Test]
    public function theMarkupIsAccessible(): void
    {
        $html = EmailFixture::renderer()->render(EmailFixture::document('b0', 12))->html;
        self::assertStringContainsString('<html lang="de-AT" dir="ltr"', $html);
        self::assertSame(1, substr_count($html, '<h1'));
        preg_match_all('/<table\b[^>]*>/', $html, $tables);
        self::assertGreaterThan(20, count($tables[0]));
        foreach ($tables[0] as $table) {
            self::assertStringContainsString('role="presentation"', $table);
        }
        preg_match_all('/<img\b[^>]*>/', $html, $images);
        self::assertCount(6, $images[0]);
        foreach ($images[0] as $image) {
            self::assertMatchesRegularExpression('/ alt="[^"]*"/', $image);
            self::assertMatchesRegularExpression('/ width="\d+" height="\d+"/', $image);
        }
        // With images blocked the alt text is all there is: none is empty.
        self::assertSame(0, substr_count($html, ' alt=""'));
        // Body text is at least 16 px, links are underlined, a button names its target.
        self::assertStringContainsString('font-size:16px;line-height:26px', $html);
        preg_match_all('/<a\b[^>]*>/', $html, $links);
        foreach ($links[0] as $link) {
            self::assertTrue(
                str_contains($link, 'text-decoration:underline') || str_contains($link, 'aria-label="Weiterlesen: ') || str_contains($link, 'display:block'),
                $link,
            );
        }
        self::assertStringContainsString('aria-label="Weiterlesen: Fünfzehn Farbwelten, eine Vorlage"', $html);
    }

    #[Test]
    public function withoutALogoTheNameOfTheSiteStandsInTheHeader(): void
    {
        $html = EmailFixture::renderer()->render(EmailFixture::document('b0', 1, ColorScheme::LightDark, false))->html;
        self::assertStringNotContainsString('logo', $html);
        self::assertMatchesRegularExpression('#<p[^>]*font-weight:700[^>]*>Desiderio Lab</p>#', $html);
    }

    #[Test]
    public function aListenerCanChangeWhatTheTemplateGets(): void
    {
        $dispatcher = new class () implements EventDispatcherInterface {
            public function dispatch(object $event): object
            {
                if ($event instanceof BeforeIssueRenderedEvent) {
                    $event->setVariable('title', 'Changed by a listener');
                }

                return $event;
            }
        };
        $html = EmailFixture::renderer($dispatcher)->render(EmailFixture::document('b0', 1))->html;
        self::assertMatchesRegularExpression('#<h1[^>]*>Changed by a listener</h1>#', $html);
    }

    #[Test]
    public function theTextVersionHoldsEveryItemWithItsLink(): void
    {
        $text = EmailFixture::renderer()->render(EmailFixture::document('b0', 3))->text;
        self::assertStringStartsWith("Lab-Brief Jänner 2027\n14. Jänner 2027\n\nGuten Morgen,", $text);
        self::assertStringContainsString("Fünfzehn Farbwelten, eine Vorlage\nDie Themenvorlagen folgen", $text);
        self::assertStringContainsString('https://newsletter.example/de/beitraege/farbwelten?utm_source=newsletter&utm_medium=email', $text);
        self::assertStringContainsString("im Archiv\n(https://newsletter.example/de/archiv?utm_source=newsletter", $text);
        self::assertStringContainsString("Bis zum nächsten Mal,\nIhr Team vom Desiderio Lab", $text);
        self::assertStringContainsString('Registereintrag: Handelsgericht Wien, FN 000000 x', $text);
        self::assertStringContainsString('Impressum und Offenlegung: https://newsletter.example/de/impressum?utm_source', $text);
        self::assertStringNotContainsString('<', $text);
    }

    /**
     * @return list<string>
     */
    private static function htmlErrors(string $html): array
    {
        $previous = libxml_use_internal_errors(true);
        $document = new \DOMDocument();
        $document->loadHTML($html, LIBXML_NONET);
        // libxml knows HTML 4: it reports the elements and attributes of HTML 5 that it does not know.
        $errors = array_values(array_filter(
            array_map(static fn(\LibXMLError $error): string => trim($error->message), libxml_get_errors()),
            static fn(string $message): bool => !str_contains($message, 'Tag time invalid'),
        ));
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $errors;
    }
}
