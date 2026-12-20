<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Email;

use Webconsulting\WebconNewsletter\Domain\Dto\EmailDocument;

/**
 * The text version: title, date, introduction, per item title, text and URL, then the footer with
 * the unsubscribe tag. Written from the same document as the HTML. Brevo builds the text part it
 * sends by itself; this one is for the preview, the checks, the dry run and a later transport.
 */
class PlainTextRenderer
{
    private const int WIDTH = 72;

    /**
     * @param array<string, string> $labels from EmailLabels
     * @param \Closure(string): string $link from LinkDecorator, for https links
     * @param \Closure(string): string $editorialLink the same, mail addresses allowed
     */
    public function render(EmailDocument $document, array $labels, string $dateLine, \Closure $link, \Closure $editorialLink, bool $test = false): string
    {
        $guard = TagEscaper::guard(...);
        $rule = str_repeat('-', self::WIDTH);
        $blocks = [
            self::wrap($guard($document->title)) . "\n" . $guard($dateLine),
            self::wrap(RichText::toText($document->introHtml, $editorialLink)),
        ];
        foreach ($document->items as $item) {
            $url = $link($item->url);
            $blocks[] = $rule;
            $blocks[] = implode("\n", array_filter([
                self::wrap($guard($item->title)),
                self::wrap($guard($item->text)),
                $url === '' ? '' : TagEscaper::url($url),
            ], static fn(string $line): bool => $line !== ''));
        }
        $blocks[] = $rule;
        $blocks[] = self::wrap($guard($document->closing));
        $blocks[] = implode("\n", array_filter([
            self::wrap($guard($test ? $labels['test_notice'] : $document->footer->reason)),
            $test ? '' : $labels['footer_unsubscribe'] . ': ' . TagEscaper::UNSUBSCRIBE,
            $test || $document->footer->preferencesFormId === '' ? '' : $labels['footer_preferences'] . ': ' . TagEscaper::PREFERENCES,
        ], static fn(string $line): bool => $line !== ''));
        foreach (FooterText::company($document->footer, $labels) as $group) {
            $blocks[] = implode("\n", array_map(static fn(string $line): string => self::wrap($guard($line)), $group));
        }
        $blocks[] = implode("\n", array_map(
            static fn(array $entry): string => $entry['label'] . ': ' . ($entry['url'] === TagEscaper::MIRROR ? $entry['url'] : TagEscaper::url($entry['url'])),
            FooterText::links($document->footer, $labels, $link, $test),
        ));
        $blocks[] = self::wrap($guard($document->footer->note));
        $blocks = array_filter(array_map(trim(...), $blocks), static fn(string $block): bool => $block !== '');

        return TagEscaper::releaseText(implode("\n\n", $blocks)) . "\n";
    }

    /** Lines of at most 72 characters, counted in characters, not bytes. A long word stays whole. */
    private static function wrap(string $text): string
    {
        $lines = [];
        foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", trim($text))) as $paragraph) {
            $line = '';
            foreach (preg_split('/[ \t]+/u', trim($paragraph), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
                if ($line !== '' && mb_strlen($line . ' ' . $word) > self::WIDTH) {
                    $lines[] = $line;
                    $line = $word;
                } else {
                    $line = $line === '' ? $word : $line . ' ' . $word;
                }
            }
            $lines[] = $line;
        }

        return implode("\n", $lines);
    }
}
