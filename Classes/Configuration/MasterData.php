<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Configuration;

use Webconsulting\WebconNewsletter\Domain\Enum\TransportName;

/** The newsletter's settings of one site, typed and with their fallbacks applied. */
final readonly class MasterData
{
    /** The languages that have standard texts and double opt-in templates of their own. */
    public const array LANGUAGES = ['en', 'de', 'zh', 'hu'];

    /**
     * @param TransportName $transport what the setting says. TransportFactory decides what is used
     * @param string $apiKeyIdentifier name of the secret in the vault, never the key
     * @param list<int> $defaultListIds
     * @param list<int> $exclusionListIds
     * @param list<string> $testAddresses
     * @param string $updateFormId Brevo's form where a reader changes topics and address, empty for none
     * @param array<string, LanguageTexts> $texts by two-letter code
     * @param list<int> $pageDoktypes
     */
    public function __construct(
        public string $siteIdentifier,
        public TransportName $transport = TransportName::DryRun,
        public int $storagePid = 0,
        public string $apiKeyIdentifier = '',
        public int $apiKeyOwner = 0,
        public array $defaultListIds = [],
        public array $exclusionListIds = [],
        public int $senderId = 0,
        public string $replyTo = '',
        public array $testAddresses = [],
        public CompanyData $company = new CompanyData(),
        public LegalData $legal = new LegalData(),
        public DesignData $design = new DesignData(),
        public SignupData $signup = new SignupData(),
        public ClientTestData $clientTest = new ClientTestData(),
        public array $texts = [],
        public array $pageDoktypes = [1],
        public int $newsDetailPid = 0,
        public int $maxItems = 40,
        public bool $fourEyes = false,
        public UtmData $utm = new UtmData(),
        public string $updateFormId = '',
    ) {}

    /** The standard texts of a language ("de" or "de-AT"), empty ones when the language has none. */
    public function textsFor(string $language): LanguageTexts
    {
        $code = strtolower(substr($language, 0, 2));

        return $this->texts[$code] ?? new LanguageTexts($code);
    }
}
