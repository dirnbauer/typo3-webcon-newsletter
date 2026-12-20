<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Email;

/**
 * Brevo evaluates "{{ }}" and "{% %}" in the HTML it gets. Only the templates may write such tags,
 * and only the three below. Every brace that comes from an editor, a record or the master data is
 * swapped for a stand-in before rendering and written as a character reference afterwards, so it
 * reaches the reader as text and Brevo never sees it as a tag.
 */
final class TagEscaper
{
    public const string UNSUBSCRIBE = '{{ unsubscribe }}';
    public const string MIRROR = '{{ mirror }}';
    /** Brevo's "update profile" form. Written only when the master data name that form. */
    public const string PREFERENCES = '{{ update_profile }}';
    public const array ALLOWED = [self::UNSUBSCRIBE, self::MIRROR, self::PREFERENCES];

    // Private-use characters: they survive Fluid's escaping untouched and mean nothing in a text.
    private const string OPEN = "\u{E000}";
    private const string CLOSE = "\u{E001}";

    /** Call on every text that is not written by a template, before it is rendered. */
    public static function guard(string $text): string
    {
        return strtr(str_replace([self::OPEN, self::CLOSE], '', $text), ['{' => self::OPEN, '}' => self::CLOSE]);
    }

    /** Braces of a URL are not text: they are encoded. */
    public static function url(string $url): string
    {
        return strtr(str_replace([self::OPEN, self::CLOSE], '', $url), ['{' => '%7B', '}' => '%7D']);
    }

    /** The rendered HTML: the stand-ins become character references. */
    public static function releaseHtml(string $html): string
    {
        return strtr($html, [self::OPEN => '&#123;', self::CLOSE => '&#125;']);
    }

    /** The rendered text: a word joiner after each brace keeps two of them from meeting. */
    public static function releaseText(string $text): string
    {
        return strtr($text, [self::OPEN => "{\u{2060}", self::CLOSE => "}\u{2060}"]);
    }

    /**
     * What is left of "{{", "{%" and "{#" once the allowed tags are taken out: empty for a clean mail.
     *
     * @return list<string>
     */
    public static function foreignTags(string $rendered): array
    {
        preg_match_all('/\{[{%#].{0,30}/su', str_replace(self::ALLOWED, '', $rendered), $matches);

        return $matches[0];
    }
}
