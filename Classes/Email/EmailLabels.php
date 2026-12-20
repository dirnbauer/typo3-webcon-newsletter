<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Email;

use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/** The fixed words of the mail, in the language of the issue. From Resources/Private/Language/email.xlf. */
class EmailLabels
{
    public const array KEYS = [
        'header.webVersion', 'item.read', 'item.readTitle', 'item.aiImage', 'badge.pages', 'badge.news',
        'footer.unsubscribe', 'footer.preferences', 'footer.register', 'footer.vatId', 'footer.representatives', 'footer.authority',
        'footer.chamber', 'footer.mediaOwner', 'footer.publisher', 'footer.mediaOwnerAndPublisher', 'footer.email', 'footer.phone',
        'footer.imprint', 'footer.imprintAndDisclosure', 'footer.disclosure', 'footer.privacy', 'footer.webVersion',
        'footer.links', 'test.notice',
    ];

    public function __construct(
        private readonly LanguageServiceFactory $languageServiceFactory,
    ) {}

    /**
     * @return array<string, string> key => text. A dot in a key becomes an underscore, so a template writes {settings.l.item_read}
     */
    public function forLanguage(SiteLanguage $language): array
    {
        $languageService = $this->languageServiceFactory->create($language->getLocale());
        $labels = [];
        foreach (self::KEYS as $key) {
            $labels[str_replace('.', '_', $key)] = $languageService->sL('webcon_newsletter.email:' . $key);
        }

        return $labels;
    }
}
