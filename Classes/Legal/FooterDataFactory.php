<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Legal;

use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use Webconsulting\WebconNewsletter\Configuration\MasterData;
use Webconsulting\WebconNewsletter\Configuration\TextPlaceholders;
use Webconsulting\WebconNewsletter\Domain\Dto\FooterData;
use Webconsulting\WebconNewsletter\Source\UrlBuilder;

/** Puts the footer together: what the master data hold and the chosen law profiles ask for. */
readonly class FooterDataFactory
{
    public function __construct(
        private UrlBuilder $urlBuilder,
    ) {}

    public function create(Site $site, SiteLanguage $language, MasterData $masterData, string $siteName): FooterData
    {
        $company = $masterData->company;
        $legal = $masterData->legal;
        $austria = $legal->follows(LawProfile::Austria);
        $disclosureInImprint = $austria && ($legal->disclosurePid === 0 || $legal->disclosurePid === $legal->imprintPid);

        return new FooterData(
            reason: TextPlaceholders::fill($masterData->textsFor($language->getLocale()->getLanguageCode())->reason, ['siteName' => $siteName, 'companyName' => $company->name]),
            companyName: $company->name,
            address: array_values(array_filter([$company->street, trim($company->postcode . ' ' . $company->city), $company->country], static fn(string $line): bool => $line !== '')),
            registerCourt: $company->registerCourt,
            registerNumber: $company->registerNumber,
            vatId: $company->vatId,
            representatives: $legal->follows(LawProfile::Germany) ? $company->representatives : '',
            authority: $company->authority,
            chamber: $company->chamber,
            mediaOwner: $austria ? $company->mediaOwner : '',
            publisher: $austria ? $company->publisher : '',
            publisherPlace: $austria && $company->mediaOwner . $company->publisher !== '' ? $company->city : '',
            email: $company->email,
            phone: $company->phone,
            imprintUrl: $this->urlBuilder->page($site, $language, $legal->imprintPid) ?? '',
            privacyUrl: $this->urlBuilder->page($site, $language, $legal->privacyPid) ?? '',
            disclosureUrl: $austria && !$disclosureInImprint ? ($this->urlBuilder->page($site, $language, $legal->disclosurePid) ?? '') : '',
            disclosureInImprint: $disclosureInImprint,
            note: $masterData->textsFor($language->getLocale()->getLanguageCode())->footerNote ?: $masterData->design->footerNote,
            preferencesFormId: $masterData->updateFormId,
        );
    }
}
