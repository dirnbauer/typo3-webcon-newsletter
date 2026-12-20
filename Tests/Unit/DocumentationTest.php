<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;
use Webconsulting\WebconNewsletter\Domain\ErrorCode;

/** What the documentation names exists: settings, commands, classes, error codes, variables and files. */
final class DocumentationTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../';

    #[Test]
    public function everyNamedSettingExists(): void
    {
        $definitions = Yaml::parseFile(self::ROOT . 'Configuration/Sets/WebconNewsletter/settings.definitions.yaml');
        self::assertIsArray($definitions);
        self::assertIsArray($definitions['settings']);
        $settings = array_map(strval(...), array_keys($definitions['settings']));
        foreach (self::named('/`(newsletter\.[A-Za-z0-9.*]+)/') as $name) {
            // Added by somebody who follows the guide for a new language.
            $name = str_replace('.fr', '.de', $name);
            self::assertNotSame([], array_filter($settings, static fn(string $setting): bool => fnmatch($name, $setting)), $name);
        }
    }

    #[Test]
    public function everyNamedCommandExistsAndEveryCommandIsNamed(): void
    {
        preg_match_all("/#\[AsCommand\('([^']+)'/", self::sources(), $commands);
        $named = self::named('/(?:`|typo3 )((?:newsletter|webcon-newsletter):[a-z:-]+)/');
        sort($commands[1]);

        self::assertSame($commands[1], $named);
    }

    #[Test]
    public function everyNamedOptionExists(): void
    {
        foreach (self::named('/`--([a-z-]+)/') as $option) {
            self::assertTrue(str_contains(self::sources(), "addOption('" . $option . "'") || $option === 'check', $option);
        }
    }

    #[Test]
    public function everyNamedClassExists(): void
    {
        foreach (self::named('/(Webconsulting\\\\WebconNewsletter\\\\[A-Za-z\\\\]+)/') as $class) {
            $file = self::ROOT . 'Classes/' . str_replace('\\', '/', substr($class, strlen('Webconsulting\\WebconNewsletter\\')));
            self::assertTrue(is_file($file . '.php') || is_dir($file), $class);
        }
    }

    #[Test]
    public function everyErrorCodeIsExplained(): void
    {
        $codes = array_column(ErrorCode::cases(), 'value');
        self::assertSame($codes, self::named('/`(NL-\d{4})`/'));
    }

    #[Test]
    public function everyNamedVariableIsRead(): void
    {
        foreach (self::named('/`((?:BREVO|NEWSLETTER|WEBCON)_[A-Z_]+)/') as $variable) {
            self::assertStringContainsString("'" . $variable . "'", self::sources());
        }
    }

    #[Test]
    public function everyNamedFileExists(): void
    {
        foreach (self::named('/`((?:Resources|Configuration|Tests|Build)\/[A-Za-z0-9\/.]+)/') as $file) {
            self::assertFileExists(self::ROOT . $file);
        }
    }

    /**
     * @return list<string> the first group of the pattern, sorted
     */
    private static function named(string $pattern): array
    {
        $files = [self::ROOT . 'README.md', self::ROOT . 'CHANGELOG.md', ...(glob(self::ROOT . 'Documentation/{,*/}*.rst', GLOB_BRACE) ?: [])];
        preg_match_all($pattern, implode("\n", array_map(static fn(string $file): string => (string)file_get_contents($file), $files)), $matches);
        $names = array_map(static fn(string $name): string => rtrim($name, '.'), array_values(array_unique($matches[1])));
        sort($names);
        self::assertNotSame([], $names, $pattern);

        return $names;
    }

    private static function sources(): string
    {
        $sources = '';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . 'Classes', \FilesystemIterator::SKIP_DOTS)) as $file) {
            $sources .= $file instanceof \SplFileInfo ? (string)file_get_contents($file->getPathname()) : '';
        }

        return $sources;
    }
}
