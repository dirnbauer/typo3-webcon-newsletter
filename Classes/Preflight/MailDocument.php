<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight;

use Dom\Element;
use Dom\HTMLDocument;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/** The finished mail as a mail program reads it. */
#[Exclude]
final readonly class MailDocument
{
    private HTMLDocument $document;

    public function __construct(string $html)
    {
        $this->document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
    }

    /**
     * A link to one of Brevo's tags that a reader can see: with words in it, and not inside
     * something that is hidden.
     */
    public function hasVisibleLink(string $tag): bool
    {
        foreach ($this->document->querySelectorAll('a[href]') as $link) {
            if (preg_match('/^\s*\{\{\s*' . preg_quote($tag, '/') . '\s*\}\}\s*$/', (string)$link->getAttribute('href')) === 1
                && preg_match('/[\p{L}\p{N}]/u', (string)$link->textContent) === 1
                && !self::isHidden($link)
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Where the links lead, without Brevo's tags, mail addresses, phone numbers and jumps inside the mail.
     *
     * @return list<string>
     */
    public function links(): array
    {
        $links = [];
        foreach ($this->document->querySelectorAll('a[href]') as $link) {
            $href = trim((string)$link->getAttribute('href'));
            if (preg_match('/^(\{\{.*\}\}|mailto:.+|tel:.+|#.*)$/i', $href) !== 1) {
                $links[$href] = true;
            }
        }

        return array_map(strval(...), array_keys($links));
    }

    /**
     * @return list<array{src: string, alt: string}>
     */
    public function images(): array
    {
        $images = [];
        foreach ($this->document->querySelectorAll('img') as $image) {
            $src = trim((string)$image->getAttribute('src'));
            $images[] = ['src' => $src, 'alt' => (string)$image->getAttribute('alt')];
        }

        return array_values(array_unique($images, SORT_REGULAR));
    }

    private static function isHidden(Element $element): bool
    {
        for ($node = $element; $node instanceof Element; $node = $node->parentElement) {
            $style = (string)preg_replace('/\s+/', '', strtolower((string)$node->getAttribute('style')));
            if ($node->hasAttribute('hidden') || preg_match('/(^|;)(display:none|visibility:hidden|opacity:0(\.0+)?(;|$)|mso-hide:all|font-size:0(px|em|rem|pt|%)?(;|!|$))/', $style) === 1) {
                return true;
            }
        }

        return false;
    }
}
