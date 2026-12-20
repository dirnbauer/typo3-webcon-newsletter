<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** German, Chinese and Hungarian say everything the English label files say. */
final class TranslationsTest extends TestCase
{
    /** Language => the plural forms its ICU patterns have. An exact number such as "=0" is free. */
    private const array PLURAL_FORMS = [
        'de' => ['one', 'other'],
        'zh' => ['other'],
        'hu' => ['one', 'other'],
    ];

    /** Names and formats that are the same in every language. */
    private const array SAME_EVERYWHERE = ['Brevo', 'Powermail', 'URL', '{name} <{email}>', '{size} KB'];

    /** Words that happen to be spelled as in English. */
    private const array SAME_IN = [
        'de' => ['(optional)', 'Desktop, 600 px', 'Details', 'Links', 'Mail', 'Name', 'News', 'Newsletter', 'Preset', 'System', 'Teaser', 'Text', 'Theme', 'Version'],
        'zh' => [],
        'hu' => ['E-mail'],
    ];

    /** @return iterable<string, array{string, string}> */
    public static function files(): iterable
    {
        $root = dirname(__DIR__, 2);
        foreach ([...(glob($root . '/Resources/Private/Language/*.xlf') ?: []), ...(glob($root . '/Configuration/Sets/*/labels.xlf') ?: [])] as $file) {
            if (preg_match('/^(?:de|zh|hu)\./', basename($file)) === 1) {
                continue;
            }
            foreach (array_keys(self::PLURAL_FORMS) as $language) {
                yield $language . ' ' . basename($file) => [$language, $file];
            }
        }
    }

    #[Test]
    #[DataProvider('files')]
    public function translationIsComplete(string $language, string $file): void
    {
        $english = self::units($file, 'source');
        $translated = dirname($file) . '/' . $language . '.' . basename($file);
        self::assertFileExists($translated);
        self::assertNotSame([], $english);
        // The same ids, translated from the sentence that English has today.
        self::assertSame($english, self::units($translated, 'source'));

        $same = [...self::SAME_EVERYWHERE, ...self::SAME_IN[$language]];
        foreach (self::units($translated, 'target') as $id => $target) {
            $source = $english[$id];
            self::assertNotSame('', trim($target), $id . ' is empty.');
            if ($target === $source) {
                self::assertContains($target, $same, $id . ' is still English.');
            }
            self::assertSame(self::placeholders($source), self::placeholders($target), $id);
            self::assertFormats('en', $source, $id);
            self::assertFormats($language, $target, $id);
            self::assertSame(self::pluralForms($source) === [] ? [] : self::PLURAL_FORMS[$language], self::pluralForms($target), $id);
        }
    }

    /** The accessible name of "Read on" must begin with the text people see (WCAG 2.5.3). */
    #[Test]
    public function readOnKeepsItsVisibleText(): void
    {
        $folder = dirname(__DIR__, 2) . '/Resources/Private/Language/';
        foreach (['email.xlf' => 'source', 'de.email.xlf' => 'target', 'zh.email.xlf' => 'target', 'hu.email.xlf' => 'target'] as $file => $element) {
            $units = self::units($folder . $file, $element);
            self::assertNotSame('', $units['item.read'], $file);
            $title = 'Design & 100% {Fluid}';
            $label = \MessageFormatter::formatMessage($element === 'source' ? 'en' : substr($file, 0, 2), $units['item.readTitle'], ['title' => $title]);
            self::assertIsString($label, $file);
            self::assertTrue(str_starts_with($label, $units['item.read']), $file);
            self::assertStringContainsString($title, $label, $file);
        }
    }

    /** A pattern PHP cannot format would reach the screen raw, for example "{count}" next to "{count, plural, …}". */
    private static function assertFormats(string $language, string $pattern, string $id): void
    {
        preg_match_all('/\{(\w+)[,}]/', $pattern, $names);
        self::assertIsString(\MessageFormatter::formatMessage($language, $pattern, array_fill_keys($names[1], 3)), $id . ': ' . intl_get_error_message());
    }

    /** @return array<string, string> id => text */
    private static function units(string $file, string $element): array
    {
        $units = [];
        $xml = simplexml_load_file($file);
        self::assertInstanceOf(\SimpleXMLElement::class, $xml, $file);
        foreach ($xml->file->unit as $unit) {
            $units[(string)$unit['id']] = (string)$unit->segment->{$element};
        }

        return $units;
    }

    /** @return list<string> names of the arguments, each once, and "%s" */
    private static function placeholders(string $text): array
    {
        // A one-word branch such as "other {Warnings}" looks like an argument, so its selector rules it out.
        preg_match_all('/(?<!one |other |yes |=0 |=1 )\{(\w+(?:, (?:number|plural|select))?)[,}]|%[sd]/', $text, $found);
        $names = array_values(array_unique(array_map(static fn(string $name, string $all): string => $name === '' ? $all : $name, $found[1], $found[0])));
        sort($names);

        return $names;
    }

    /** @return list<string> */
    private static function pluralForms(string $text): array
    {
        if (!str_contains($text, ', plural,')) {
            return [];
        }
        preg_match_all('/\b(zero|one|two|few|many|other) \{/', $text, $found);
        $forms = array_values(array_unique($found[1]));
        sort($forms);

        return $forms;
    }
}
