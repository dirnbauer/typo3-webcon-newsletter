<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup;

use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Configuration\MasterDataFactory;
use Webconsulting\WebconNewsletter\Configuration\TextPlaceholders;
use Webconsulting\WebconNewsletter\Domain\Dto\ConsentText;
use Webconsulting\WebconNewsletter\Support\Cast;

/** The consent text and the purpose line of the master data, ready to show. */
readonly class ConsentTextProvider
{
    public function __construct(
        private MasterDataFactory $masterDataFactory,
    ) {}

    public function forLanguage(Site $site, int $languageId): ConsentText
    {
        $masterData = $this->masterDataFactory->forSite($site);
        $language = $site->getLanguageById($languageId);
        $texts = $masterData->textsFor($language->getLocale()->getLanguageCode());
        if ($texts->consent === '') {
            $texts = $masterData->textsFor('en');
        }
        $siteName = $language->getWebsiteTitle()
            ?: (Cast::string($site->getConfiguration()['websiteTitle'] ?? '') ?: $masterData->company->name ?: $site->getBase()->getHost());
        $values = ['siteName' => $siteName, 'companyName' => $masterData->company->name ?: $siteName];

        return new ConsentText(TextPlaceholders::fill($texts->consent, $values), TextPlaceholders::fill($texts->purpose, $values));
    }
}
