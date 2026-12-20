<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Email;

use Webconsulting\WebconNewsletter\Domain\Dto\FooterData;

/**
 * The company block and the legal links of the footer, in the order the plan gives (section 11),
 * as lines. The HTML and the text version are written from the same lines, so they cannot differ.
 */
final class FooterText
{
    /**
     * @param array<string, string> $labels
     * @return list<list<string>> groups of lines: company and address, register, media owner, contact
     */
    public static function company(FooterData $footer, array $labels): array
    {
        $labelled = static fn(string $label, string $value): string => trim($value) === '' ? '' : $labels[$label] . ': ' . trim($value);
        $register = trim($footer->registerCourt . ($footer->registerCourt !== '' && $footer->registerNumber !== '' ? ', ' : '') . $footer->registerNumber);
        $place = $footer->publisherPlace !== '' ? ', ' . $footer->publisherPlace : '';
        $media = $footer->mediaOwner !== '' && $footer->mediaOwner === $footer->publisher
            ? [$labels['footer_mediaOwnerAndPublisher'] . ': ' . $footer->mediaOwner . $place]
            : [
                $footer->mediaOwner === '' ? '' : $labels['footer_mediaOwner'] . ': ' . $footer->mediaOwner . $place,
                $footer->publisher === '' ? '' : $labels['footer_publisher'] . ': ' . $footer->publisher . $place,
            ];
        $groups = [
            [$footer->companyName, implode(', ', $footer->address)],
            [$labelled('footer_email', $footer->email), $labelled('footer_phone', $footer->phone)],
            [
                $labelled('footer_register', $register),
                $labelled('footer_vatId', $footer->vatId),
                $labelled('footer_representatives', $footer->representatives),
                $labelled('footer_authority', $footer->authority),
                $labelled('footer_chamber', $footer->chamber),
            ],
            $media,
        ];
        $groups = array_map(static fn(array $lines): array => array_values(array_filter(array_map(trim(...), $lines), static fn(string $line): bool => $line !== '')), $groups);

        return array_values(array_filter($groups, static fn(array $lines): bool => $lines !== []));
    }

    /**
     * @param array<string, string> $labels
     * @param \Closure(string): string $link
     * @return list<array{label: string, url: string}> imprint, disclosure, privacy and the web version
     */
    public static function links(FooterData $footer, array $labels, \Closure $link, bool $test = false): array
    {
        $links = [
            ['label' => $labels[$footer->disclosureInImprint ? 'footer_imprintAndDisclosure' : 'footer_imprint'], 'url' => $link($footer->imprintUrl)],
            ['label' => $labels['footer_disclosure'], 'url' => $link($footer->disclosureUrl)],
            ['label' => $labels['footer_privacy'], 'url' => $link($footer->privacyUrl)],
            ['label' => $labels['footer_webVersion'], 'url' => $test ? '' : TagEscaper::MIRROR],
        ];

        return array_values(array_filter($links, static fn(array $entry): bool => $entry['url'] !== ''));
    }
}
