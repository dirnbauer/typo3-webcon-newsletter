<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup\Powermail;

use Symfony\Component\DependencyInjection\Attribute\Exclude;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * The newsletter fields of one Powermail plugin. Read from the FlexForm itself: Powermail drops empty
 * values when it merges its settings, and an empty consent marker has a meaning here.
 */
#[Exclude]
final readonly class PluginOptions
{
    private const string PREFIX = 'settings.flexform.main.';

    /**
     * @param int $listId 0 is the site's default list
     * @param string $consentMarker empty: sending the form is the sign-up itself
     * @param bool $signupOnly Powermail keeps no copy and sends no mails
     * @param bool $powermailOptIn Powermail's own double opt-in is on
     */
    public function __construct(
        public bool $enabled = false,
        public int $listId = 0,
        public string $emailMarker = 'email',
        public string $consentMarker = 'newsletter',
        public bool $signupOnly = false,
        public bool $powermailOptIn = false,
    ) {}

    public static function fromFlexForm(mixed $flexForm): self
    {
        $data = is_string($flexForm) ? GeneralUtility::xml2array($flexForm) : $flexForm;
        $main = is_array($data) ? Cast::map($data['data']['main']['lDEF'] ?? []) : [];
        $value = static function (string $name, string $default = '') use ($main): string {
            $field = $main[self::PREFIX . $name] ?? null;

            return is_array($field) && isset($field['vDEF']) ? trim(Cast::string($field['vDEF'])) : $default;
        };

        return new self(
            enabled: Cast::bool($value('newsletter')),
            listId: max(0, Cast::int($value('newsletterList'))),
            emailMarker: $value('newsletterEmail') ?: 'email',
            consentMarker: $value('newsletterConsent', 'newsletter'),
            signupOnly: Cast::bool($value('newsletterOnly')),
            powermailOptIn: Cast::bool($value('optin')),
        );
    }

    /** One person would have to confirm two mails. Then no sign-up is made at all. */
    public function isConfiguredTwice(): bool
    {
        return $this->enabled && $this->powermailOptIn;
    }

    public function isActive(): bool
    {
        return $this->enabled && !$this->powermailOptIn;
    }
}
