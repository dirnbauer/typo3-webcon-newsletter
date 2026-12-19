<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit\Email;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconNewsletter\Email\TokenRepository;

final class TokenRepositoryTest extends TestCase
{
    /** Foreground, surface, least ratio: every pair of text and surface the components paint. */
    private const array PAIRS = [
        ['foreground', 'background', 4.5],
        ['card-foreground', 'card', 4.5],
        ['muted-foreground', 'background', 4.5],
        ['muted-foreground', 'card', 4.5],
        ['muted-foreground', 'muted', 4.5],
        ['foreground', 'muted', 4.5],
        ['primary-foreground', 'primary', 4.5],
        ['link', 'card', 4.5],
        ['link', 'background', 4.5],
        ['link', 'muted', 4.5],
    ];

    #[Test]
    public function holdsFifteenPresetsEachLightAndDark(): void
    {
        $repository = new TokenRepository();
        self::assertCount(15, $repository->presets());
        foreach ($repository->presets() as $preset) {
            $tokens = $repository->forPreset($preset);
            foreach (['light', 'dark'] as $scheme) {
                self::assertSame(TokenRepository::TOKENS, array_keys($tokens[$scheme]), $preset . ' ' . $scheme);
                foreach ($tokens[$scheme] as $name => $value) {
                    self::assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $value, $preset . ' ' . $scheme . ' ' . $name);
                    // Clients that invert by themselves treat pure white and black as "not styled".
                    self::assertNotContains($value, ['#ffffff', '#000000'], $preset . ' ' . $scheme . ' ' . $name);
                }
            }
            self::assertGreaterThanOrEqual(0, $tokens['radius']);
            self::assertContains($tokens['font'], ['sans', 'mono']);
            self::assertContains($tokens['fontHeading'], ['sans', 'mono']);
        }
    }

    #[Test]
    public function customAndUnknownPresetsUseTheNeutralOne(): void
    {
        $repository = new TokenRepository();
        self::assertSame($repository->forPreset('b0'), $repository->forPreset('custom'));
        self::assertSame($repository->forPreset('b0'), $repository->forPreset('no-such-preset'));
        self::assertFalse($repository->has('custom'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function presetsAndSchemes(): iterable
    {
        foreach (new TokenRepository()->presets() as $preset) {
            yield $preset . ' light' => [$preset, 'light'];
            yield $preset . ' dark' => [$preset, 'dark'];
        }
    }

    #[Test]
    #[DataProvider('presetsAndSchemes')]
    public function textHoldsItsContrast(string $preset, string $scheme): void
    {
        $all = new TokenRepository()->forPreset($preset);
        $tokens = $scheme === 'dark' ? $all['dark'] : $all['light'];
        foreach (self::PAIRS as [$text, $surface, $least]) {
            $ratio = self::contrast($tokens[$text], $tokens[$surface]);
            self::assertGreaterThanOrEqual($least, $ratio, sprintf('%s on %s is %.2f:1 in %s %s', $text, $surface, $ratio, $preset, $scheme));
        }
    }

    #[Test]
    public function theCommittedFileMatchesTheInstalledDesiderio(): void
    {
        // The script finds Desiderio beside this package or in vendor, and says with 2 that it did not.
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../../../Build/Scripts/generate-email-tokens.php') . ' --check 2>&1', $output, $exitCode);
        if ($exitCode === 2) {
            self::markTestSkipped('Desiderio is not installed beside this package.');
        }
        self::assertSame(0, $exitCode, implode("\n", $output));
    }

    private static function contrast(string $first, string $second): float
    {
        $luminance = static function (string $hex): float {
            $channels = array_map(static function (string $pair): float {
                $value = hexdec($pair) / 255;

                return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
            }, str_split(substr($hex, 1), 2));

            return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
        };
        $a = $luminance($first);
        $b = $luminance($second);

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }
}
