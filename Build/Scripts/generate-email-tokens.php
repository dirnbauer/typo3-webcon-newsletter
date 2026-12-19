<?php

declare(strict_types=1);

/**
 * Writes Resources/Private/Email/Tokens/tokens.php from Desiderio's theme.
 *
 * E-mail clients know neither CSS variables nor oklch() nor color-mix(). This script follows the
 * cascade of shadcn-theme.css for every preset in light and dark, resolves var() and color-mix(),
 * paints translucent colours onto their surface and converts the result to sRGB hex.
 *
 * Usage: php Build/Scripts/generate-email-tokens.php [path/to/shadcn-theme.css] [--check] [--stdout]
 *   --check   writes nothing, exits with 1 when the committed file differs
 *   --stdout  prints the file instead of writing it
 */

namespace Webconsulting\WebconNewsletter\Build;

const TARGET = __DIR__ . '/../../Resources/Private/Email/Tokens/tokens.php';
const CANDIDATES = [
    __DIR__ . '/../../../desiderio/Resources/Public/Css/shadcn-theme.css',
    __DIR__ . '/../../../../vendor/webconsulting/desiderio/Resources/Public/Css/shadcn-theme.css',
    __DIR__ . '/../../.Build/vendor/webconsulting/desiderio/Resources/Public/Css/shadcn-theme.css',
];

/** The preset of :root. Desiderio calls it b0. */
const BASE_PRESET = 'b0';

/** Token of the mail => [token of the theme, the surface a translucent value is painted on]. */
const TOKENS = [
    'background' => ['background', 'background'],
    'foreground' => ['foreground', 'background'],
    'card' => ['card', 'background'],
    'card-foreground' => ['card-foreground', 'card'],
    'primary' => ['primary', 'card'],
    'primary-foreground' => ['primary-foreground', 'primary'],
    'muted' => ['muted', 'background'],
    'muted-foreground' => ['muted-foreground', 'background'],
    'border' => ['border', 'card'],
    'link' => ['d-primary-text', 'card'],
];

/**
 * @return array<string, array<string, string>> selector => declarations, later rules of one selector merged
 */
function topLevelRules(string $css): array
{
    $css = (string)preg_replace('#/\*.*?\*/#s', '', $css);
    $rules = [];
    $depth = 0;
    $selector = '';
    $buffer = '';
    $skip = 0;
    foreach (str_split($css) as $character) {
        if ($character === '{') {
            $depth++;
            if ($depth === 1) {
                $selector = trim((string)preg_replace('/\s+/', ' ', $buffer));
                $buffer = '';
                // Media queries hold layout values only.
                $skip = str_starts_with($selector, '@') ? 1 : 0;
                continue;
            }
        } elseif ($character === '}') {
            $depth--;
            if ($depth === 0) {
                if ($skip === 0) {
                    foreach (explode(';', $buffer) as $declaration) {
                        if (preg_match('/^\s*--([a-z0-9-]+)\s*:\s*(.+?)\s*$/is', $declaration, $match) === 1) {
                            $rules[$selector][$match[1]] = $match[2];
                        }
                    }
                }
                $buffer = '';
                continue;
            }
        }
        $buffer .= $character;
    }

    return $rules;
}

/**
 * @param array<string, string> $scope
 * @return array{0: float, 1: float, 2: float, 3: float}|null lightness, chroma, hue, alpha
 */
function resolve(string $value, array $scope, int $depth = 0): ?array
{
    $value = trim($value);
    if ($depth > 10) {
        return null;
    }
    if (strcasecmp($value, 'transparent') === 0) {
        return [0.0, 0.0, 0.0, 0.0];
    }
    if (preg_match('/^var\(\s*--([a-z0-9-]+)\s*\)$/i', $value, $match) === 1) {
        return isset($scope[$match[1]]) ? resolve($scope[$match[1]], $scope, $depth + 1) : null;
    }
    if (preg_match('/^color-mix\(\s*in\s+oklch\s*,\s*(.+)\)$/is', $value, $match) === 1) {
        return mix($match[1], $scope, $depth);
    }
    if (preg_match('/^oklch\(\s*([0-9.]+%?)\s+([0-9.]+%?)\s+([0-9.]+|none)\s*(?:\/\s*([0-9.]+%?))?\s*\)$/i', $value, $match) === 1) {
        $number = static fn(string $raw): float => str_ends_with($raw, '%') ? (float)rtrim($raw, '%') / 100 : (float)$raw;

        return [
            $number($match[1]),
            $number($match[2]),
            strcasecmp($match[3], 'none') === 0 ? 0.0 : (float)$match[3],
            ($match[4] ?? '') !== '' ? $number($match[4]) : 1.0,
        ];
    }

    return null;
}

/**
 * @param array<string, string> $scope
 * @return array{0: float, 1: float, 2: float, 3: float}|null
 */
function mix(string $arguments, array $scope, int $depth): ?array
{
    $parts = [];
    $buffer = '';
    $nesting = 0;
    foreach (str_split($arguments) as $character) {
        $nesting += $character === '(' ? 1 : ($character === ')' ? -1 : 0);
        if ($character === ',' && $nesting === 0) {
            $parts[] = $buffer;
            $buffer = '';
            continue;
        }
        $buffer .= $character;
    }
    $parts[] = $buffer;
    if (count($parts) !== 2) {
        return null;
    }
    $colors = [];
    $weights = [];
    foreach ($parts as $part) {
        $part = trim($part);
        $weight = null;
        if (preg_match('/\s([0-9.]+)%$/', $part, $percentage) === 1) {
            $weight = (float)$percentage[1] / 100;
            $part = trim(substr($part, 0, -strlen($percentage[0])));
        }
        $color = resolve($part, $scope, $depth + 1);
        if ($color === null) {
            return null;
        }
        $colors[] = $color;
        $weights[] = $weight;
    }
    // A missing percentage takes the rest, two missing ones share.
    $first = $weights[0] ?? ($weights[1] === null ? 0.5 : 1 - $weights[1]);
    $second = $weights[1] ?? 1 - $first;
    $total = $first + $second;
    if ($total <= 0) {
        return null;
    }
    $first /= $total;
    $second /= $total;
    $alpha = $colors[0][3] * $first + $colors[1][3] * $second;
    if ($alpha <= 0) {
        return [0.0, 0.0, 0.0, 0.0];
    }
    $channel = static fn(int $index): float => ($colors[0][$index] * $colors[0][3] * $first + $colors[1][$index] * $colors[1][3] * $second) / $alpha;
    // A colour without chroma has no hue to pull the other one towards.
    $hueWeights = [$colors[0][1] > 0 ? $colors[0][3] * $first : 0.0, $colors[1][1] > 0 ? $colors[1][3] * $second : 0.0];
    $hue = array_sum($hueWeights) > 0 ? ($colors[0][2] * $hueWeights[0] + $colors[1][2] * $hueWeights[1]) / array_sum($hueWeights) : 0.0;

    return [$channel(0), $channel(1), $hue, min(1.0, $alpha)];
}

/**
 * @return array{0: float, 1: float, 2: float} linear sRGB, not clipped
 */
function linear(float $lightness, float $chroma, float $hue): array
{
    $a = $chroma * cos(deg2rad($hue));
    $b = $chroma * sin(deg2rad($hue));
    $l = ($lightness + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
    $m = ($lightness - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
    $s = ($lightness - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;

    return [
        4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
        -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
        -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
    ];
}

/**
 * sRGB between 0 and 1. A colour outside the gamut is clipped per channel: that is what browsers
 * paint for the website (and what Desiderio's own contrast audit measures), so the mail gets the
 * colour the site shows.
 *
 * @param array{0: float, 1: float, 2: float, 3: float} $oklch
 * @return array{0: float, 1: float, 2: float}
 */
function srgb(array $oklch): array
{
    return array_map(static function (float $value): float {
        $value = max(0.0, min(1.0, $value));

        return $value <= 0.0031308 ? 12.92 * $value : 1.055 * $value ** (1 / 2.4) - 0.055;
    }, linear($oklch[0], $oklch[1], $oklch[2]));
}

/**
 * @param array<string, string> $scope
 * @return array{0: float, 1: float, 2: float} sRGB, painted onto its surface when translucent
 */
function paint(string $token, string $surface, array $scope): array
{
    $color = resolve('var(--' . $token . ')', $scope);
    if ($color === null) {
        throw new \RuntimeException('Token --' . $token . ' cannot be resolved.', 1766188001);
    }
    $rgb = srgb($color);
    if ($color[3] >= 1.0 || $surface === $token) {
        return $rgb;
    }
    $below = paint($surface, $surface, $scope);

    return [
        $rgb[0] * $color[3] + $below[0] * (1 - $color[3]),
        $rgb[1] * $color[3] + $below[1] * (1 - $color[3]),
        $rgb[2] * $color[3] + $below[2] * (1 - $color[3]),
    ];
}

/**
 * @param array{0: float, 1: float, 2: float} $rgb
 */
function hex(array $rgb): string
{
    $hex = sprintf('#%02x%02x%02x', ...array_map(static fn(float $value): int => (int)round($value * 255), $rgb));

    // Clients that invert colours on their own treat pure white and pure black as "not styled".
    return ['#ffffff' => '#fefefe', '#000000' => '#010101'][$hex] ?? $hex;
}

/** "sans" or "mono": web fonts do not load reliably in mail, so a font becomes a system stack. */
function fontFamily(string $token, array $scope): string
{
    $value = $scope[$token] ?? '';
    for ($depth = 0; $depth < 5 && preg_match('/^var\(\s*--([a-z0-9-]+)\s*\)$/i', trim($value), $match) === 1; $depth++) {
        $value = $scope[$match[1]] ?? '';
    }

    return preg_match('/^\s*"?[^,]*mono/i', $value) === 1 ? 'mono' : 'sans';
}

/**
 * @return array<string, array<string, mixed>>
 */
function build(string $css): array
{
    $rules = topLevelRules($css);
    preg_match_all('/^body\[data-shadcn-preset="([^"]+)"\]/m', $css, $matches);
    $presets = array_values(array_unique([BASE_PRESET, ...$matches[1]]));
    $result = [];
    foreach ($presets as $preset) {
        $own = 'body[data-shadcn-preset="' . $preset . '"]';
        // The order the browser applies them in: html, then body by specificity and position.
        $light = [...($rules[':root'] ?? []), ...($rules['body'] ?? []), ...($rules[$own] ?? [])];
        $dark = [...($rules[':root'] ?? []), ...($rules['.dark'] ?? []), ...($rules['body'] ?? []), ...($rules[$own] ?? []), ...($rules['.dark body'] ?? []), ...($rules['.dark ' . $own] ?? [])];
        $entry = [];
        foreach (['light' => $light, 'dark' => $dark] as $scheme => $scope) {
            foreach (TOKENS as $name => [$token, $surface]) {
                $entry[$scheme][$name] = hex(paint($token, $surface, $scope));
            }
        }
        if (preg_match('/^([0-9.]+)rem$/', trim($light['radius'] ?? ''), $radius) !== 1) {
            throw new \RuntimeException('Preset ' . $preset . ' has no radius in rem.', 1766188002);
        }
        $entry['radius'] = (int)round((float)$radius[1] * 16);
        $entry['font'] = fontFamily('d-font-sans', $light);
        $entry['fontHeading'] = fontFamily('d-font-heading', $light);
        $result[$preset] = $entry;
    }

    return $result;
}

/**
 * @param array<string, array<string, mixed>> $tokens
 */
function export(array $tokens): string
{
    $lines = [
        '<?php',
        '',
        'declare(strict_types=1);',
        '',
        '/*',
        ' * Generated by Build/Scripts/generate-email-tokens.php from Desiderio\'s shadcn-theme.css. Do not edit:',
        ' * change the theme, then run the script. A test fails when this file is out of date.',
        ' */',
        'return [',
    ];
    foreach ($tokens as $preset => $entry) {
        $lines[] = '    ' . var_export((string)$preset, true) . ' => [';
        foreach (['light', 'dark'] as $scheme) {
            $pairs = [];
            foreach ($entry[$scheme] as $name => $value) {
                $pairs[] = var_export($name, true) . ' => ' . var_export($value, true);
            }
            $lines[] = '        ' . var_export($scheme, true) . ' => [' . implode(', ', $pairs) . '],';
        }
        $lines[] = '        \'radius\' => ' . $entry['radius'] . ', \'font\' => ' . var_export($entry['font'], true) . ', \'fontHeading\' => ' . var_export($entry['fontHeading'], true) . ',';
        $lines[] = '    ],';
    }
    $lines[] = '];';

    return implode("\n", $lines) . "\n";
}

// Run as a script only: the test includes this file for its functions.
if (PHP_SAPI === 'cli' && realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    $arguments = array_slice($_SERVER['argv'] ?? [], 1);
    $paths = array_values(array_filter($arguments, static fn(string $argument): bool => !str_starts_with($argument, '--')));
    $source = current(array_filter($paths !== [] ? $paths : CANDIDATES, 'is_file'));
    if ($source === false) {
        fwrite(STDERR, "shadcn-theme.css not found. Give its path as the first argument.\n");
        exit(2);
    }
    $content = export(build((string)file_get_contents($source)));
    if (in_array('--stdout', $arguments, true)) {
        echo $content;
        exit(0);
    }
    if (in_array('--check', $arguments, true)) {
        $same = is_file(TARGET) && file_get_contents(TARGET) === $content;
        fwrite(STDERR, $same ? "tokens.php is up to date.\n" : "tokens.php is out of date. Run this script without --check.\n");
        exit($same ? 0 : 1);
    }
    if (!is_dir(dirname(TARGET))) {
        mkdir(dirname(TARGET), 0775, true);
    }
    file_put_contents(TARGET, $content);
    fwrite(STDERR, 'Wrote ' . count(build((string)file_get_contents($source))) . " presets.\n");
}
