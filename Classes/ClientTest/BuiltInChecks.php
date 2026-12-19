<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\ClientTest;

use Webconsulting\WebconNewsletter\Contract\EmailRendererInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\CheckState;
use Webconsulting\WebconNewsletter\Domain\Enum\ColorScheme;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Email\EmailDocumentFactory;
use Webconsulting\WebconNewsletter\Email\TokenRepository;

/**
 * What can be said about a mail without sending it anywhere: size, links, images, contrast, headings,
 * language and the text part. Local and free; no request leaves the server, so a link is checked for
 * its form, not for an answer.
 *
 * @phpstan-type Scheme array<string, string>
 */
readonly class BuiltInChecks
{
    /** Gmail clips a message above about 102 KB, and the clipped part is the footer. */
    public const int SIZE_WARNING = 80 * 1024;
    public const int SIZE_BLOCKING = 100 * 1024;
    public const float CONTRAST = 4.5;
    /** Brevo fills these in. */
    private const array TAGS = ['{{ unsubscribe }}', '{{ mirror }}', '{{ update_profile }}'];
    /** Text on its background, as the mail components pair them. */
    private const array PAIRS = [
        ['foreground', 'background'],
        ['card-foreground', 'card'],
        ['muted-foreground', 'background'],
        ['primary-foreground', 'primary'],
        ['link', 'card'],
    ];
    private const string LABELS = 'webcon_newsletter.clienttests:check.';

    public function __construct(
        private EmailDocumentFactory $documentFactory,
        private EmailRendererInterface $renderer,
        private TokenRepository $tokens,
    ) {}

    /**
     * @return list<PreflightResult>
     */
    public function forIssue(Issue $issue): array
    {
        $document = $this->documentFactory->forIssue($issue);
        $mail = $this->renderer->render($document);
        $preset = $this->tokens->forPreset($document->preset);

        return self::analyse($mail->html, $mail->text, $preset['light'], $document->design->colorScheme === ColorScheme::LightOnly ? null : $preset['dark']);
    }

    /**
     * @param Scheme $light
     * @param Scheme|null $dark null: the mail is sent light only
     *
     * @return list<PreflightResult>
     */
    public static function analyse(string $html, string $text, array $light, ?array $dark): array
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return [
            self::size(strlen($html)),
            self::links($dom),
            self::images($dom),
            self::contrast('contrastLight', $light),
            ...($dark === null ? [] : [self::contrast('contrastDark', $dark)]),
            self::headings($dom),
            self::language($dom),
            self::textPart($text),
        ];
    }

    /** WCAG 2 contrast ratio of two hex colours. */
    public static function ratio(string $first, string $second): float
    {
        $a = self::luminance($first);
        $b = self::luminance($second);

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    private static function size(int $bytes): PreflightResult
    {
        $state = match (true) {
            $bytes >= self::SIZE_BLOCKING => CheckState::Blocking,
            $bytes >= self::SIZE_WARNING => CheckState::Warning,
            default => CheckState::Passed,
        };

        return self::result('size', $state, ['kilobytes' => (int)ceil($bytes / 1024)]);
    }

    private static function links(\DOMDocument $dom): PreflightResult
    {
        $bad = [];
        $count = 0;
        foreach ($dom->getElementsByTagName('a') as $link) {
            $count++;
            $target = trim($link->getAttribute('href'));
            $fine = str_starts_with($target, 'https://') || str_starts_with($target, 'mailto:') || str_starts_with($target, 'tel:') || in_array($target, self::TAGS, true);
            if (!$fine) {
                $bad[] = ($target === '' ? '–' : $target) . ' (' . self::words($link->textContent) . ')';
            } elseif (self::words($link->textContent) === '' && $link->getElementsByTagName('img')->length === 0) {
                $bad[] = $target;
            }
        }

        return self::result('links', $bad === [] ? CheckState::Passed : CheckState::Blocking, ['count' => $bad === [] ? $count : count($bad)], $bad);
    }

    private static function images(\DOMDocument $dom): PreflightResult
    {
        $bad = [];
        $count = 0;
        foreach ($dom->getElementsByTagName('img') as $image) {
            $count++;
            $source = trim($image->getAttribute('src'));
            // An empty alt is right for decoration, a missing one never.
            if (!str_starts_with($source, 'https://') || !$image->hasAttribute('alt') || !$image->hasAttribute('width')) {
                $bad[] = $source === '' ? '–' : $source;
            }
        }

        return self::result('images', $bad === [] ? CheckState::Passed : CheckState::Blocking, ['count' => $bad === [] ? $count : count($bad)], $bad);
    }

    /**
     * @param Scheme $scheme
     */
    private static function contrast(string $check, array $scheme): PreflightResult
    {
        $bad = [];
        $lowest = 21.0;
        foreach (self::PAIRS as [$text, $background]) {
            if (!isset($scheme[$text], $scheme[$background])) {
                continue;
            }
            $ratio = self::ratio($scheme[$text], $scheme[$background]);
            $lowest = min($lowest, $ratio);
            if ($ratio < self::CONTRAST) {
                $bad[] = sprintf('%s / %s: %.1f:1', $text, $background, $ratio);
            }
        }

        return self::result($check, $bad === [] ? CheckState::Passed : CheckState::Blocking, ['ratio' => number_format($lowest, 1, '.', '')], $bad);
    }

    private static function headings(\DOMDocument $dom): PreflightResult
    {
        $levels = [];
        $nodes = (new \DOMXPath($dom))->query('//h1|//h2|//h3|//h4|//h5|//h6');
        foreach ($nodes === false ? [] : $nodes as $heading) {
            $levels[] = (int)substr($heading->nodeName, 1);
        }
        $first = count(array_keys($levels, 1, true));
        $skipped = false;
        foreach ($levels as $index => $level) {
            $skipped = $skipped || $level > ($levels[$index - 1] ?? 0) + 1;
        }
        $state = $first === 1 && !$skipped ? CheckState::Passed : CheckState::Warning;

        return self::result('headings', $state, ['count' => count($levels)], $state === CheckState::Passed ? [] : ['h' . implode(' › h', $levels)]);
    }

    private static function language(\DOMDocument $dom): PreflightResult
    {
        $language = trim($dom->documentElement?->getAttribute('lang') ?? '');

        return self::result('language', $language === '' ? CheckState::Blocking : CheckState::Passed, ['language' => $language]);
    }

    private static function textPart(string $text): PreflightResult
    {
        $state = match (true) {
            trim($text) === '' => CheckState::Blocking,
            !str_contains($text, '{{ unsubscribe }}') => CheckState::Blocking,
            default => CheckState::Passed,
        };

        return self::result(trim($text) === '' ? 'textMissing' : 'text', $state, ['lines' => substr_count(trim($text), "\n") + 1]);
    }

    /**
     * @param array<string, int|string> $arguments
     * @param list<string> $details
     */
    private static function result(string $check, CheckState $state, array $arguments = [], array $details = []): PreflightResult
    {
        return new PreflightResult($check, $state, self::LABELS . $check . '.' . $state->value, $arguments, details: array_slice($details, 0, 10));
    }

    private static function words(string $text): string
    {
        return mb_substr(trim((string)preg_replace('/\s+/u', ' ', $text)), 0, 60);
    }

    private static function luminance(string $hex): float
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        $channels = array_map(static function (string $pair): float {
            $value = hexdec($pair) / 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(str_pad($hex, 6, '0'), 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }
}
