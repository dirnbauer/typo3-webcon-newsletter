<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Email;

use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use Webconsulting\WebconNewsletter\Configuration\MasterDataFactory;
use Webconsulting\WebconNewsletter\Configuration\TextPlaceholders;
use Webconsulting\WebconNewsletter\Configuration\UtmData;
use Webconsulting\WebconNewsletter\Domain\Dto\EmailDocument;
use Webconsulting\WebconNewsletter\Domain\Dto\EmailItem;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Model\IssueItem;
use Webconsulting\WebconNewsletter\Domain\Repository\ItemRepository;
use Webconsulting\WebconNewsletter\Legal\FooterDataFactory;

/**
 * Builds the document of an issue: its items, the standard texts where the issue has none of its
 * own, the footer and the theme. Every screen and every check uses this one way to a mail:
 * EmailRendererInterface::render($factory->forIssue($issue)).
 */
readonly class EmailDocumentFactory
{
    public function __construct(
        private SiteFinder $siteFinder,
        private MasterDataFactory $masterDataFactory,
        private ItemRepository $items,
        private FooterDataFactory $footerDataFactory,
    ) {}

    /**
     * @param string $preset another preset than the issue's, for a preview
     */
    public function forIssue(Issue $issue, string $preset = ''): EmailDocument
    {
        $site = $this->siteFinder->getSiteByIdentifier($issue->siteIdentifier);
        $language = $site->getLanguageById($issue->languageId);
        $masterData = $this->masterDataFactory->forSite($site);
        $texts = $masterData->textsFor($language->getLocale()->getLanguageCode());
        $siteName = self::siteName($site, $language->getWebsiteTitle(), $masterData->company->name);
        $placeholders = [
            'siteName' => $siteName,
            'companyName' => $masterData->company->name,
            'occasion' => $issue->occasion,
            'issueDate' => self::formatDate($issue->issueDate, $language->getLocale()->getName()),
        ];
        // The standard text is plain: it becomes HTML here, once.
        $intro = $issue->intro !== ''
            ? $issue->intro
            : self::paragraphs(TextPlaceholders::fill($texts->intro, $placeholders));

        return new EmailDocument(
            issue: $issue,
            site: $site,
            language: $language,
            title: $issue->title,
            date: $issue->issueDate,
            subject: $issue->subject,
            preheader: $issue->preheader !== '' ? $issue->preheader : self::excerpt($intro, 110),
            introHtml: $intro,
            closing: TextPlaceholders::fill($texts->closing, $placeholders),
            items: array_map(static fn(IssueItem $item): EmailItem => new EmailItem(
                title: $item->title,
                text: $item->text,
                url: $item->url,
                source: $item->source,
                imageFileUid: $item->showImage ? $item->picture() : 0,
                aiImageAlt: $item->showImage && !$item->imageFileUid && $item->aiImageFileUid ? $item->aiImageAlt : null,
                fallbackAlt: $item->imageFileUid ? $item->aiImageAlt : '',
                date: $item->recordDate,
            ), $this->items->findByIssue($issue->uid, false)),
            footer: $this->footerDataFactory->create($site, $language, $masterData, $siteName),
            preset: $preset ?: ($issue->preset ?: $masterData->design->preset),
            design: $masterData->design,
            utm: new UtmData($masterData->utm->enabled, $masterData->utm->source, $masterData->utm->medium, self::campaign($issue)),
            siteName: $siteName,
        );
    }

    /** Plain text of some HTML, cut at a word. */
    public static function excerpt(string $html, int $length): string
    {
        $text = html_entity_decode(strip_tags((string)preg_replace('#<(br|/p|/li|/h\d)\b#i', ' $0', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string)preg_replace('/\s+/u', ' ', $text));
        if (mb_strlen($text) <= $length) {
            return $text;
        }
        $cut = mb_substr($text, 0, $length - 1);
        $space = mb_strrpos($cut, ' ');

        return rtrim($space !== false && $space > $length / 2 ? mb_substr($cut, 0, $space) : $cut, " \u{a0},;:-") . '…';
    }

    /** The same for every recipient: the year and month of the issue, and its name where it is Latin. */
    private static function campaign(Issue $issue): string
    {
        $name = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower((string)iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $issue->title))), '-');

        return substr($issue->issueDate->format('Y-m') . ($name === '' ? '' : '-' . $name), 0, 80);
    }

    private static function siteName(Site $site, string $languageTitle, string $companyName): string
    {
        $title = trim($languageTitle) ?: trim((string)($site->getConfiguration()['websiteTitle'] ?? ''));

        return $title ?: ($companyName ?: $site->getBase()->getHost());
    }

    private static function paragraphs(string $text): string
    {
        $paragraphs = preg_split('/\n\s*\n/', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode('', array_map(static fn(string $paragraph): string => '<p>' . nl2br(htmlspecialchars($paragraph), false) . '</p>', $paragraphs));
    }

    private static function formatDate(\DateTimeImmutable $date, string $locale): string
    {
        $formatter = new \IntlDateFormatter($locale, \IntlDateFormatter::LONG, \IntlDateFormatter::NONE, $date->getTimezone());

        return (string)$formatter->format($date);
    }
}
