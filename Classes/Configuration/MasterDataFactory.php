<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Configuration;

use TYPO3\CMS\Core\Settings\SettingsInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteSettingsService;
use Webconsulting\WebconNewsletter\Domain\Enum\ColorScheme;
use Webconsulting\WebconNewsletter\Domain\Enum\StatusPage;
use Webconsulting\WebconNewsletter\Domain\Enum\TrackingDecision;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportName;
use Webconsulting\WebconNewsletter\Legal\LawProfile;
use Webconsulting\WebconNewsletter\Support\Cast;

/** Reads the site settings "newsletter.*" into MasterData. */
readonly class MasterDataFactory
{
    public const string PREFIX = 'newsletter.';

    public function __construct(
        private SiteSettingsService $siteSettingsService,
    ) {}

    public function forSite(Site $site): MasterData
    {
        return $this->fromSettings($site->getIdentifier(), $site->getSettings());
    }

    /**
     * Straight from the files, past TYPO3's cached site configuration: for the form that has just
     * saved them.
     */
    public function freshForSite(Site $site): MasterData
    {
        return $this->fromSettings($site->getIdentifier(), $this->siteSettingsService->getUncachedSettings($site));
    }

    public function fromSettings(string $siteIdentifier, SettingsInterface $settings): MasterData
    {
        $raw = static fn(string $key): mixed => $settings->has($key) ? $settings->get($key) : null;
        $get = static fn(string $key): mixed => $raw(self::PREFIX . $key);
        $string = static fn(string $key): string => trim(Cast::string($get($key)));
        $int = static fn(string $key): int => max(0, Cast::int($get($key)));

        $defaultListIds = Cast::uids($get('brevo.defaultListIds')) ?: Cast::uids($raw('desiderio.forms.brevo.listIds'));
        $signupListIds = Cast::uids($get('signup.listIds')) ?: $defaultListIds;
        $profiles = array_values(array_filter(array_map(
            static fn(string $code): ?LawProfile => LawProfile::tryFrom(strtolower($code)),
            Cast::strings($get('legal.profiles') ?? ['de', 'at', 'ch']),
        )));
        $fallbackTemplate = max(0, Cast::int($raw('desiderio.forms.brevo.doubleOptInTemplateId')));

        $texts = [];
        $templateIds = [];
        foreach (MasterData::LANGUAGES as $language) {
            $texts[$language] = new LanguageTexts(
                language: $language,
                intro: $string('texts.' . $language . '.intro'),
                reason: $string('texts.' . $language . '.reason'),
                footerNote: $string('texts.' . $language . '.footerNote'),
                closing: $string('texts.' . $language . '.closing'),
                consent: $string('texts.' . $language . '.consent'),
                purpose: $string('texts.' . $language . '.purpose'),
                topics: self::topics(Cast::strings($get('texts.' . $language . '.topics'))),
            );
            $templateIds[$language] = $int('signup.doiTemplateId.' . $language) ?: $fallbackTemplate;
        }
        $pages = [];
        foreach (StatusPage::cases() as $page) {
            $pages[$page->value] = $int('signup.pages.' . $page->value);
        }

        return new MasterData(
            siteIdentifier: $siteIdentifier,
            transport: TransportName::tryFrom($string('transport')) ?? TransportName::DryRun,
            storagePid: $int('storagePid'),
            apiKeyIdentifier: $string('brevo.apiKeyIdentifier'),
            apiKeyOwner: $int('brevo.apiKeyOwner'),
            defaultListIds: $defaultListIds,
            exclusionListIds: Cast::uids($get('brevo.exclusionListIds')),
            senderId: $int('brevo.senderId'),
            replyTo: $string('brevo.replyTo'),
            testAddresses: Cast::strings($get('brevo.testAddresses')),
            company: new CompanyData(
                name: $string('company.name'),
                street: $string('company.street'),
                postcode: $string('company.postcode'),
                city: $string('company.city'),
                country: $string('company.country'),
                registerCourt: $string('company.registerCourt'),
                registerNumber: $string('company.registerNumber'),
                vatId: $string('company.vatId'),
                representatives: $string('company.representatives'),
                authority: $string('company.authority'),
                chamber: $string('company.chamber'),
                mediaOwner: $string('company.mediaOwner'),
                publisher: $string('company.publisher'),
                phone: $string('company.phone'),
                email: $string('company.email'),
            ),
            legal: new LegalData(
                profiles: $profiles,
                imprintPid: $int('legal.imprintPid'),
                privacyPid: $int('legal.privacyPid'),
                disclosurePid: $int('legal.disclosurePid'),
                processingAgreementDate: self::day($string('legal.processingAgreementDate')),
                tracking: TrackingDecision::tryFrom($string('legal.tracking')) ?? TrackingDecision::Undecided,
                trackingVerifiedDate: self::day($string('legal.trackingVerifiedDate')),
                listUnsubscribeSeenDate: self::day($string('legal.listUnsubscribeSeenDate')),
            ),
            design: new DesignData(
                preset: ($string('design.preset') ?: trim(Cast::string($raw('desiderio.shadcn.preset')))) ?: DesignData::DEFAULT_PRESET,
                colorScheme: ColorScheme::tryFrom($string('design.colorScheme')) ?? ColorScheme::LightDark,
                logo: $string('design.logo'),
                logoDark: $string('design.logoDark'),
                footerNote: $string('design.footerNote'),
            ),
            signup: new SignupData(
                listIds: $signupListIds,
                femanagerListIds: Cast::uids($get('signup.femanagerListIds')) ?: $signupListIds,
                topicListIds: Cast::uids($get('signup.topicListIds')),
                templateIds: $templateIds,
                pages: $pages,
                askTrackingConsent: Cast::bool($get('signup.askTrackingConsent') ?? false),
                storeIp: Cast::bool($get('signup.storeIp') ?? false),
                requestLifetimeDays: $int('signup.requestLifetimeDays') ?: 30,
            ),
            clientTest: new ClientTestData(
                service: $string('clientTest.service'),
                inboxAddress: $string('clientTest.inboxAddress'),
                reportUrl: $string('clientTest.reportUrl'),
                apiKeyIdentifier: $string('clientTest.apiKeyIdentifier'),
                apiKeyOwner: $int('clientTest.apiKeyOwner'),
            ),
            texts: $texts,
            pageDoktypes: Cast::uids($get('sources.pageDoktypes')) ?: [1],
            newsDetailPid: $int('sources.newsDetailPid'),
            maxItems: $int('sources.maxItems') ?: 40,
            fourEyes: Cast::bool($get('approval.fourEyes') ?? false),
            updateFormId: $string('brevo.updateFormId'),
            utm: new UtmData(
                enabled: Cast::bool($get('utm.enabled') ?? true),
                source: $string('utm.source') ?: 'newsletter',
                medium: $string('utm.medium') ?: 'email',
            ),
        );
    }

    /** A day as 2027-01-31. Anything else counts as not set, so a check asks for it again. */
    private static function day(string $value): ?\DateTimeImmutable
    {
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $day !== false && $day->format('Y-m-d') === $value ? $day : null;
    }

    /**
     * @param list<string> $lines "12: Product news"
     *
     * @return array<int, string>
     */
    private static function topics(array $lines): array
    {
        $topics = [];
        foreach ($lines as $line) {
            [$id, $name] = array_pad(explode(':', $line, 2), 2, '');
            if (Cast::int($id) > 0 && trim($name) !== '') {
                $topics[Cast::int($id)] = trim($name);
            }
        }

        return $topics;
    }
}
