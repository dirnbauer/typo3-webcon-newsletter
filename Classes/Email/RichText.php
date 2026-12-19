<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Email;

/**
 * The introduction is the one rich text of the mail. It arrives as an editor wrote it and leaves
 * with bold, italic, links, lists, paragraphs and line breaks only, every element carrying its
 * styles inline. Everything else is dropped: unknown elements keep their text, scripts and styles
 * lose it.
 */
final class RichText
{
    private const array INLINE = ['b' => 'strong', 'strong' => 'strong', 'i' => 'em', 'em' => 'em'];
    private const array DROPPED = ['script', 'style', 'head', 'title', 'iframe', 'object', 'template', 'svg', 'math'];

    /**
     * @param \Closure(string): string $link gives the URL to write for a href, or an empty string to drop the link
     * @param string $linkAttributes attributes of a link, already escaped: class and style
     * @return string HTML with the braces of the text guarded (TagEscaper::guard)
     */
    public static function toHtml(string $html, \Closure $link, string $linkAttributes): string
    {
        $body = self::parse($html);
        if ($body === null) {
            return '';
        }
        $blocks = self::blocks($body, $link, $linkAttributes);
        $last = count($blocks) - 1;
        $result = '';
        foreach ($blocks as $index => [$tag, $content]) {
            $margin = $index === $last ? '0' : '0 0 16px';
            $result .= match ($tag) {
                'p' => '<p style="margin:' . $margin . '">' . $content . '</p>',
                default => '<' . $tag . ' style="margin:' . $margin . ';padding:0 0 0 24px">' . $content . '</' . $tag . '>',
            };
        }

        return $result;
    }

    /**
     * @param \Closure(string): string $link
     * @return string plain text with the braces guarded: paragraphs apart, list items with a dash, links with their URL
     */
    public static function toText(string $html, \Closure $link): string
    {
        $body = self::parse($html);
        if ($body === null) {
            return '';
        }
        $lines = [];
        foreach (self::blocks($body, $link, '', true) as [$tag, $content]) {
            $lines[] = $content;
        }

        return implode("\n\n", $lines);
    }

    private static function parse(string $html): ?\DOMElement
    {
        if (trim($html) === '') {
            return null;
        }
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><html><body><div>' . $html . '</div></body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $body = $document->getElementsByTagName('body')->item(0);

        return $body instanceof \DOMElement ? $body : null;
    }

    /**
     * @param \Closure(string): string $link
     * @return list<array{0: string, 1: string}> tag (p, ul, ol) and content
     */
    private static function blocks(\DOMNode $parent, \Closure $link, string $linkAttributes, bool $text = false): array
    {
        $blocks = [];
        $loose = '';
        $flush = static function () use (&$blocks, &$loose, $text): void {
            $trimmed = $text ? trim($loose) : trim((string)preg_replace('#^(\s|<br>)+|(\s|<br>)+$#', '', $loose));
            if ($trimmed !== '') {
                $blocks[] = ['p', $trimmed];
            }
            $loose = '';
        };
        foreach ($parent->childNodes as $node) {
            $name = $node instanceof \DOMElement ? strtolower($node->tagName) : '';
            if (in_array($name, self::DROPPED, true)) {
                continue;
            }
            if ($name === 'ul' || $name === 'ol') {
                $flush();
                $items = [];
                $number = 0;
                foreach ($node->childNodes as $item) {
                    if (!$item instanceof \DOMElement || strtolower($item->tagName) !== 'li') {
                        continue;
                    }
                    $content = trim(self::inline($item, $link, $linkAttributes, $text));
                    if ($content === '') {
                        continue;
                    }
                    $number++;
                    $items[] = $text ? ($name === 'ol' ? $number . '. ' : '- ') . $content : '<li style="margin:0 0 6px">' . $content . '</li>';
                }
                if ($items !== []) {
                    $blocks[] = [$name, implode($text ? "\n" : '', $items)];
                }
                continue;
            }
            if (in_array($name, ['p', 'div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'section', 'article', 'body', 'html'], true)) {
                $flush();
                // A block may hold lists or further blocks: walk it the same way.
                foreach (self::blocks($node, $link, $linkAttributes, $text) as $block) {
                    $blocks[] = $block;
                }
                continue;
            }
            $loose .= self::inlineNode($node, $link, $linkAttributes, $text);
        }
        $flush();

        return $blocks;
    }

    /**
     * @param \Closure(string): string $link
     */
    private static function inline(\DOMNode $parent, \Closure $link, string $linkAttributes, bool $text): string
    {
        $result = '';
        foreach ($parent->childNodes as $node) {
            $result .= self::inlineNode($node, $link, $linkAttributes, $text);
        }

        return $result;
    }

    /**
     * @param \Closure(string): string $link
     */
    private static function inlineNode(\DOMNode $node, \Closure $link, string $linkAttributes, bool $text): string
    {
        if ($node instanceof \DOMText) {
            $value = TagEscaper::guard((string)preg_replace('/\s+/u', ' ', $node->nodeValue ?? ''));

            return $text ? $value : htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
        }
        if (!$node instanceof \DOMElement) {
            return '';
        }
        $name = strtolower($node->tagName);
        if (in_array($name, self::DROPPED, true)) {
            return '';
        }
        if ($name === 'br') {
            return $text ? "\n" : '<br>';
        }
        $content = self::inline($node, $link, $linkAttributes, $text);
        if (isset(self::INLINE[$name])) {
            return $text || trim($content) === '' ? $content : '<' . self::INLINE[$name] . '>' . $content . '</' . self::INLINE[$name] . '>';
        }
        if ($name === 'a') {
            $url = TagEscaper::url($link($node->getAttribute('href')));
            if ($url === '' || trim($content) === '') {
                return $content;
            }
            if ($text) {
                $shown = preg_replace('/^mailto:/i', '', $url);

                return trim($content) === $shown ? $content : $content . ' (' . $url . ')';
            }

            return '<a href="' . htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8') . '"' . $linkAttributes . '>' . $content . '</a>';
        }

        return $content;
    }
}
