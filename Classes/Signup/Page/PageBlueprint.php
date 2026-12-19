<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup\Page;

use Webconsulting\WebconNewsletter\Domain\Enum\StatusPage;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * Which of Desiderio's content elements make a status page. The notice under the page title says what
 * happened, the next element what to do.
 *
 * @phpstan-type Element array{cType: string, text: array<string, mixed>, fields: array<string, string>, rich: list<string>, collection: array{column: string, table: string}|null}
 */
readonly class PageBlueprint
{
    private const array NOTICE = [
        'pending' => ['info', 'mail'],
        'confirmed' => ['success', 'check-circle'],
        'already' => ['info', 'check-circle'],
        'expired' => ['warning', 'alert-triangle'],
        'unsubscribed' => ['success', 'check-circle'],
        'preferences' => ['info', 'settings'],
        'error' => ['destructive', 'alert-triangle'],
    ];

    /** @return list<string> the content types the pages need */
    public function contentTypes(): array
    {
        return ['desiderio_alert', 'desiderio_howtosteps', 'desiderio_featurelist', 'desiderio_contenthighlight', 'desiderio_ctainline', 'desiderio_newslettersignup'];
    }

    /**
     * Short texts read best on Desiderio's reading page. Form and benefits side by side need the full width.
     *
     * @return array<string, int>
     */
    public function pageProperties(StatusPage $statusPage): array
    {
        return ['layout' => in_array($statusPage, [StatusPage::Expired, StatusPage::Unsubscribed], true) ? 0 : 1];
    }

    /**
     * @param array<string, mixed> $texts from PageTexts::forLanguage()
     * @param array<string, string> $links "contact", "articles", "preferences", "profile", "demo"; an empty one leaves its button out
     *
     * @return list<Element>
     */
    public function elements(StatusPage $statusPage, array $texts, array $links): array
    {
        $page = PageTexts::of($texts, $statusPage);
        [$variant, $icon] = self::NOTICE[$statusPage->value];
        $notice = self::element('desiderio_alert', ['description' => $page['lead'] ?? ''], ['variant' => $variant, 'icon' => $icon], ['description']);
        $call = static fn(string $key, string $link): array => self::element('desiderio_ctainline', Cast::map($page[$key] ?? []), ['cta_link' => $links[$link] ?? '']);
        $help = static fn(): array => self::element(
            'desiderio_contenthighlight',
            [...Cast::map($page['help'] ?? []), 'link_text' => ($links['contact'] ?? '') === '' ? '' : ($texts['contact'] ?? '')],
            ['variant' => 'muted', 'alignment' => 'left', 'link' => $links['contact'] ?? ''],
            ['content'],
        );
        $form = static fn(): array => self::element('desiderio_newslettersignup', Cast::map($page['form'] ?? []), [], [], ['column' => 'desiderio_newslettersignup_points', 'table' => 'newsletter_signup_points']);
        $features = static fn(string $key): array => self::element('desiderio_featurelist', Cast::map($page[$key] ?? []), ['shadcn_layout' => 'stacked'], [], ['column' => 'desiderio_featurelist_items', 'table' => 'feature_list_items']);

        return [$notice, ...match ($statusPage) {
            StatusPage::Pending => [
                $call('demo', 'demo'),
                self::element('desiderio_howtosteps', Cast::map($page['steps'] ?? []), [], [], ['column' => 'desiderio_howtosteps_items', 'table' => 'how_to_steps_items']),
                $help(),
            ],
            StatusPage::Confirmed => [$features('expect'), $call('next', 'articles')],
            StatusPage::Already => [$call('next', 'preferences')],
            StatusPage::Expired, StatusPage::Unsubscribed => [$form()],
            StatusPage::Preferences => [$features('ways'), ...(($links['profile'] ?? '') === '' ? [] : [$call('profile', 'profile')]), $help()],
            StatusPage::Error => [$help()],
        }];
    }

    /**
     * @param array<string, mixed> $text
     * @param array<string, string> $fields
     * @param list<string> $rich
     * @param array{column: string, table: string}|null $collection
     *
     * @return Element
     */
    private static function element(string $cType, array $text, array $fields = [], array $rich = [], ?array $collection = null): array
    {
        return ['cType' => $cType, 'text' => $text, 'fields' => $fields, 'rich' => $rich, 'collection' => $collection];
    }
}
