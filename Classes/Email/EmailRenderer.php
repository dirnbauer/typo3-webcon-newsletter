<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Email;

use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\Mime\Email;
use TYPO3Fluid\Fluid\View\TemplateView;
use Webconsulting\WebconNewsletter\Components\EmailComponentCollection;
use Webconsulting\WebconNewsletter\Contract\EmailRendererInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\EmailDocument;
use Webconsulting\WebconNewsletter\Domain\Dto\RenderedEmail;
use Webconsulting\WebconNewsletter\Domain\Enum\ColorScheme;
use Webconsulting\WebconNewsletter\Event\BeforeIssueRenderedEvent;

/**
 * Renders the mail from the e-mail components (Resources/Private/Email). The theme is resolved
 * here, at render time: the preset's values go into style and bgcolor attributes, the dark values
 * into one style block. Plain Fluid without a request, so the same document gives the same bytes
 * in the backend, on the command line and in a test.
 *
 * @phpstan-import-type Preset from TokenRepository
 */
#[AsAlias(EmailRendererInterface::class)]
readonly class EmailRenderer implements EmailRendererInterface
{
    private const string TEMPLATE = __DIR__ . '/../../Resources/Private/Email/Templates/Newsletter.fluid.html';
    private const string CSS_MARK = '__EM_CSS__';

    /** Web fonts do not load reliably in mail: every preset font maps to a stack the device has. No quotes, they sit in attributes. */
    private const array FONTS = [
        'sans' => '-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica Neue,Helvetica,Arial,sans-serif',
        'mono' => 'ui-monospace,SFMono-Regular,Menlo,Consolas,Liberation Mono,Courier New,monospace',
    ];

    /** Short name in a template => token. */
    private const array COLORS = [
        'bg' => 'background', 'fg' => 'foreground', 'card' => 'card', 'cardFg' => 'card-foreground', 'primary' => 'primary',
        'primaryFg' => 'primary-foreground', 'muted' => 'muted', 'mutedFg' => 'muted-foreground', 'border' => 'border', 'link' => 'link',
    ];

    /** Class => [property, token]: what the dark rules swap. */
    private const array DARK_CLASSES = [
        'em-bg' => ['background-color', 'background'],
        'em-card' => ['background-color', 'card'],
        'em-muted' => ['background-color', 'muted'],
        'em-primary' => ['background-color', 'primary'],
        'em-line' => ['background-color', 'border'],
        'em-fg' => ['color', 'foreground'],
        'em-card-fg' => ['color', 'card-foreground'],
        'em-muted-fg' => ['color', 'muted-foreground'],
        'em-primary-fg' => ['color', 'primary-foreground'],
        'em-link' => ['color', 'link'],
        'em-bd' => ['border-color', 'border'],
        'em-bd-primary' => ['border-color', 'primary'],
    ];

    public function __construct(
        private TokenRepository $tokens,
        private ImageResolver $images,
        private EmailLabels $labels,
        private LinkDecorator $links,
        private PlainTextRenderer $plainText,
        private EventDispatcherInterface $eventDispatcher,
    ) {}

    public function render(EmailDocument $document): RenderedEmail
    {
        return $this->build($document, null);
    }

    public function testMessage(EmailDocument $document, string $publicOrigin): Email
    {
        $test = new TestMessage($document, $publicOrigin);
        $rendered = $this->build($document, $test);

        return $test->mail->html($rendered->html)->text($rendered->text);
    }

    private function build(EmailDocument $document, ?TestMessage $test): RenderedEmail
    {
        $labels = $this->labels->forLanguage($document->language);
        $destination = static fn(string $url): string => $test?->link($url) ?? $url;
        $link = fn(string $url): string => $destination($this->links->decorate($url, $document->site, $document->utm));
        $editorialLink = fn(string $url): string => $destination($this->links->editorial($url, $document->site, $document->utm));
        $locale = $document->language->getLocale()->getName();
        $dateLine = self::date($document->date, $locale, \IntlDateFormatter::LONG);
        $dark = $document->design->colorScheme === ColorScheme::LightDark;
        $preset = $this->tokens->forPreset($document->preset);
        $theme = self::theme($preset, $dark, $document->isRightToLeft(), $labels);

        $event = new BeforeIssueRenderedEvent($document, $this->variables($document, $theme, $dateLine, $link, $editorialLink, $dark, $test));
        $this->eventDispatcher->dispatch($event);

        $view = new TemplateView();
        $context = $view->getRenderingContext();
        $context->getViewHelperResolver()->addNamespace('em', EmailComponentCollection::class);
        // Outlook's own elements in the head (<o:OfficeDocumentSettings>) are markup, not ViewHelpers.
        $context->getViewHelperResolver()->addNamespace('o', null);
        $context->getViewHelperResolver()->addNamespace('v', null);
        $context->getTemplatePaths()->setTemplatePathAndFilename(self::TEMPLATE);
        $view->assignMultiple($event->getVariables());
        $html = self::compact((string)$view->render());
        $html = str_replace(self::CSS_MARK, self::css($preset, $dark), $html);

        return new RenderedEmail(
            TagEscaper::releaseHtml($html),
            $this->plainText->render($document, $labels, $dateLine, $link, $editorialLink, $test !== null),
        );
    }

    /**
     * What the components read as {settings}: Fluid hands this one variable down to every component.
     *
     * @param Preset $preset
     * @param array<string, string> $labels
     * @return array<string, mixed>
     */
    public static function theme(array $preset, bool $dark, bool $rightToLeft, array $labels): array
    {
        $colors = [];
        foreach (self::COLORS as $short => $token) {
            $colors[$short] = $preset['light'][$token];
        }
        // The classes exist only where the style block defines them: a light-only mail carries none.
        $class = static fn(string $name): string => $dark ? $name : '';

        return [
            'c' => $colors,
            'k' => [
                'bg' => $class('em-bg'), 'card' => $class('em-card'), 'muted' => $class('em-muted'), 'primary' => $class('em-primary'),
                'line' => $class('em-line'), 'fg' => $class('em-fg'), 'cardFg' => $class('em-card-fg'), 'mutedFg' => $class('em-muted-fg'),
                'primaryFg' => $class('em-primary-fg'), 'link' => $class('em-link'), 'bd' => $class('em-bd'), 'bdPrimary' => $class('em-bd-primary'),
                'light' => $class('em-light'), 'dark' => $class('em-dark'),
            ],
            'radius' => $preset['radius'],
            // Desiderio's --d-radius-md and -sm: controls are a little less round than cards.
            'radiusMd' => (int)round($preset['radius'] * 0.8),
            'radiusSm' => (int)round($preset['radius'] * 0.6),
            'font' => self::FONTS[$preset['font']] ?? self::FONTS['sans'],
            'fontHeading' => self::FONTS[$preset['fontHeading']] ?? self::FONTS['sans'],
            'mono' => $preset['font'] === 'mono',
            'dark' => $dark,
            'dir' => $rightToLeft ? 'rtl' : 'ltr',
            'start' => $rightToLeft ? 'right' : 'left',
            'end' => $rightToLeft ? 'left' : 'right',
            'arrow' => $rightToLeft ? '←' : '→',
            'l' => $labels,
        ];
    }

    /**
     * @param array<string, mixed> $theme
     * @param \Closure(string): string $link
     * @param \Closure(string): string $editorialLink
     * @return array<string, mixed>
     */
    private function variables(EmailDocument $document, array $theme, string $dateLine, \Closure $link, \Closure $editorialLink, bool $dark, ?TestMessage $test): array
    {
        $guard = TagEscaper::guard(...);
        $labels = $theme['l'];
        $locale = $document->language->getLocale()->getName();
        $items = [];
        foreach ($document->items as $index => $item) {
            $url = $link($item->url);
            $image = self::image($this->images->item($item->imageFileUid, $document->site, $item->fallbackAlt ?: $item->title), $test);
            if ($image !== null && $item->aiImageAlt !== null) {
                $image['alt'] = $guard($labels['item_aiImage'] . ' ' . ($item->aiImageAlt ?: $item->title));
            }
            $readTitle = \MessageFormatter::formatMessage($locale, $labels['item_readTitle'], ['title' => $item->title]);
            $items[] = [
                'title' => $guard($item->title),
                'text' => $guard($item->text),
                'url' => TagEscaper::url($url),
                'readTitle' => $guard($readTitle === false ? $labels['item_read'] : $readTitle),
                'badge' => $guard($labels['badge_' . $item->source] ?? ucfirst($item->source)),
                'date' => $item->date === null ? '' : self::date($item->date, $locale, \IntlDateFormatter::MEDIUM),
                'image' => $image,
                // One filled button per mail: the first item leads, the others follow quietly.
                'button' => $index === 0 ? 'default' : 'outline',
            ];
        }
        $siteName = $guard($document->siteName);
        $linkAttributes = ($theme['k']['link'] !== '' ? ' class="' . $theme['k']['link'] . '"' : '') . ' style="color:' . $theme['c']['link'] . ';text-decoration:underline"';

        return [
            'settings' => $theme,
            'lang' => $document->languageTag(),
            'subject' => $guard($document->subject !== '' ? $document->subject : $document->title),
            'preheader' => $guard($document->preheader),
            'cssMark' => self::CSS_MARK,
            'header' => [
                'siteName' => $siteName,
                'logo' => self::image($this->images->logo($document->design->logo, $document->site, $document->siteName), $test),
                'logoDark' => $dark ? self::image($this->images->logo($document->design->logoDark, $document->site, $document->siteName), $test) : null,
                'mirror' => $test === null ? TagEscaper::MIRROR : '',
            ],
            'title' => $guard($document->title),
            'dateLine' => $dateLine,
            'dateIso' => $document->date->format('Y-m-d'),
            'intro' => RichText::toHtml($document->introHtml, $editorialLink, $linkAttributes),
            'items' => $items,
            'closing' => $guard($document->closing),
            'footer' => [
                'reason' => $guard($test !== null ? $labels['test_notice'] : $document->footer->reason),
                'unsubscribe' => $test === null ? TagEscaper::UNSUBSCRIBE : '',
                'preferences' => $test !== null || $document->footer->preferencesFormId === '' ? '' : TagEscaper::PREFERENCES,
                'groups' => array_map(static fn(array $lines): array => array_map($guard, $lines), FooterText::company($document->footer, $labels)),
                'links' => array_map(
                    static fn(array $entry): array => ['label' => $entry['label'], 'url' => $entry['url'] === TagEscaper::MIRROR ? $entry['url'] : TagEscaper::url($entry['url'])],
                    FooterText::links($document->footer, $labels, $link, $test !== null),
                ),
                'note' => $guard($document->footer->note),
            ],
        ];
    }

    /**
     * @return array{url: string, width: int, height: int, alt: string}|null
     */
    private static function image(?EmailImage $image, ?TestMessage $test): ?array
    {
        return $image === null ? null : [
            'url' => $test?->embed($image) ?? TagEscaper::url($image->url),
            'width' => $image->width,
            'height' => $image->height,
            'alt' => TagEscaper::guard($image->alt),
        ];
    }

    private static function date(\DateTimeImmutable $date, string $locale, int $length): string
    {
        $formatter = new \IntlDateFormatter($locale, $length, \IntlDateFormatter::NONE, $date->getTimezone());

        return (string)$formatter->format($date);
    }

    /**
     * The one style block: what cannot be written inline. A client that drops it still shows the
     * complete light mail at 600 px.
     *
     * @param Preset $preset
     */
    public static function css(array $preset, bool $dark): string
    {
        $mobile = [
            '.em-px{padding-left:16px!important;padding-right:16px!important}',
            '.em-pc{padding-left:18px!important;padding-right:18px!important}',
            '.em-h1{font-size:26px!important;line-height:32px!important}',
            '.em-hy{-webkit-hyphens:auto!important;hyphens:auto!important}',
        ];
        $css = ['@media (max-width:620px){', ...$mobile, '}'];
        if (!$dark) {
            return implode("\n", $css);
        }
        $rules = [];
        foreach (self::DARK_CLASSES as $class => [$property, $token]) {
            $rules[$class] = $property . ':' . $preset['dark'][$token] . '!important';
        }
        $css[] = ':root{color-scheme:light dark;supported-color-schemes:light dark}';
        $css[] = '@media (prefers-color-scheme:dark){';
        foreach ($rules as $class => $declaration) {
            $css[] = '.' . $class . '{' . $declaration . '}';
        }
        $css[] = '.em-light{display:none!important}';
        $css[] = '.em-dark{display:block!important;max-height:none!important;overflow:visible!important}';
        $css[] = '}';
        // Outlook.com and the Outlook apps do not read the media query. They mark what they changed themselves.
        foreach ($rules as $class => $declaration) {
            $css[] = '[data-ogs' . (str_starts_with($declaration, 'color') ? 'c' : 'b') . '] .' . $class . '{' . $declaration . '}';
        }

        return implode("\n", $css);
    }

    /**
     * Templates are written to be read, the mail to be small: Gmail clips above about 102 KB.
     * White space goes where it means nothing, and every row starts a line, because a mail server
     * may refuse lines of more than 998 characters.
     */
    private static function compact(string $html): string
    {
        $html = (string)preg_replace('/\s+/u', ' ', $html);
        $structural = 'html|head|body|meta|title|style|table|tbody|tr|td|th|div|p|h[1-6]|ul|ol|li|!--\[if|!\[endif|!DOCTYPE';
        $html = (string)preg_replace('#\s?(</?(?:' . $structural . ')\b[^>]*>)\s?#i', '$1', $html);
        $html = (string)preg_replace('/ (?:class|aria-label)="\s*"/', '', $html);
        $html = (string)preg_replace_callback('/ class="([^"]+)"/', static fn(array $match): string => ' class="' . trim($match[1]) . '"', $html);
        $html = (string)preg_replace('#<(tr|table|td|/table|p|h[1-3]|div|ul|ol|li)\b#', "\n<$1", $html);

        return trim($html) . "\n";
    }
}
