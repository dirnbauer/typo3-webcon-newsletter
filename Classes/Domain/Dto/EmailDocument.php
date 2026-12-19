<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use Webconsulting\WebconNewsletter\Configuration\DesignData;
use Webconsulting\WebconNewsletter\Configuration\UtmData;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;

/**
 * Everything the mail shows, with standard texts and fallbacks already filled in. Built by
 * Email\EmailDocumentFactory, turned into HTML and text by EmailRendererInterface. All texts are
 * raw: the renderer escapes them and keeps "{{" and "{%" from being read by Brevo.
 */
final readonly class EmailDocument
{
    /**
     * @param Issue $issue for events and tests only. The renderer takes its texts from this document
     * @param string $introHtml rich text with b, strong, i, em, a, ul, ol, li, p and br only. Not yet sanitised
     * @param string $closing plain text
     * @param list<EmailItem> $items
     * @param string $preset id of the theme preset, never empty
     * @param string $siteName shown when there is no logo
     */
    public function __construct(
        public Issue $issue,
        public Site $site,
        public SiteLanguage $language,
        public string $title,
        public \DateTimeImmutable $date,
        public string $subject,
        public string $preheader,
        public string $introHtml,
        public string $closing,
        public array $items,
        public FooterData $footer,
        public string $preset,
        public DesignData $design,
        public UtmData $utm,
        public string $siteName,
    ) {}

    /** The "lang" attribute: "de-AT". */
    public function languageTag(): string
    {
        return $this->language->getHreflang();
    }

    public function isRightToLeft(): bool
    {
        return $this->language->getLocale()->isRightToLeftLanguageDirection();
    }
}
