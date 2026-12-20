<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend\MasterData;

use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Site\SiteSettingsService;
use Webconsulting\WebconNewsletter\Configuration\MasterData;
use Webconsulting\WebconNewsletter\Configuration\MasterDataFactory;
use Webconsulting\WebconNewsletter\Domain\Enum\StatusPage;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * The fields of the master data form: which there are, what the settings file holds for them, and
 * what a submitted form is worth. A field's key is its setting without "newsletter.".
 *
 * @phpstan-type Field array{key: string, type: string, label: string, args: array<string, string>, source: string, max: int, wide: bool, sub: string}
 * @phpstan-type Value int|string|bool|list<string>
 * @phpstan-type Problem array{id: string, args: array<string, int|string>}
 */
readonly class MasterDataForm
{
    public const array GROUPS = ['brevo', 'sender', 'company', 'signup', 'legal', 'design', 'texts'];
    private const array LOGO_TYPES = ['png', 'jpg', 'jpeg'];

    public function __construct(
        private SiteSettingsService $siteSettingsService,
        private SiteFinder $siteFinder,
        private ResourceFactory $resourceFactory,
    ) {}

    /**
     * The site's languages that have texts of their own: two-letter code => name.
     *
     * @return array<string, string>
     */
    public static function languages(Site $site): array
    {
        $languages = [];
        foreach ($site->getLanguages() as $language) {
            $code = strtolower($language->getLocale()->getLanguageCode());
            if (in_array($code, MasterData::LANGUAGES, true)) {
                $languages[$code] ??= $language->getTitle();
            }
        }

        return $languages;
    }

    /**
     * @return array<string, list<Field>>
     */
    public function groups(Site $site): array
    {
        $f = self::field(...);
        $languages = self::languages($site);
        $perLanguage = static function (string $pattern, string $type, string $label, int $max = 0, string $sub = '') use ($languages, $f): array {
            $fields = [];
            foreach ($languages as $code => $name) {
                $fields[] = $f(sprintf($pattern, $code), $type, label: $label, args: ['language' => $name], max: $max, wide: $type !== 'int', sub: $fields === [] ? $sub : '');
            }

            return $fields;
        };
        $pages = [];
        foreach (StatusPage::cases() as $index => $page) {
            $pages[] = $f('signup.pages.' . $page->value, 'page', sub: $index === 0 ? 'pages' : '');
        }

        return [
            'brevo' => [
                $f('transport', 'radio', source: 'transport', wide: true),
                $f('brevo.defaultListIds', 'checks', source: 'lists'),
                $f('brevo.exclusionListIds', 'checks', source: 'lists'),
                $f('brevo.testAddresses', 'lines', max: 5, wide: true),
                $f('clientTest.service', 'select', source: 'services', sub: 'testing'),
                $f('clientTest.inboxAddress', 'email'),
                $f('clientTest.reportUrl', 'url', wide: true),
            ],
            'sender' => [
                $f('brevo.senderId', 'selectInt', source: 'senders'),
                $f('brevo.replyTo', 'email'),
            ],
            'company' => [
                $f('company.name', 'text', wide: true),
                $f('company.street', 'text'),
                $f('company.postcode', 'text', max: 20),
                $f('company.city', 'text'),
                $f('company.country', 'text'),
                $f('company.registerCourt', 'text', sub: 'register'),
                $f('company.registerNumber', 'text'),
                $f('company.vatId', 'text'),
                $f('company.representatives', 'text', wide: true),
                $f('company.authority', 'text'),
                $f('company.chamber', 'text'),
                $f('company.mediaOwner', 'text', sub: 'media'),
                $f('company.publisher', 'text'),
                $f('company.phone', 'tel', max: 40, sub: 'contact'),
                $f('company.email', 'email'),
            ],
            'signup' => [
                $f('signup.listIds', 'checks', source: 'lists'),
                $f('signup.femanagerListIds', 'checks', source: 'lists'),
                $f('signup.topicListIds', 'checks', source: 'lists'),
                $f('brevo.updateFormId', 'text', max: 24),
                ...$perLanguage('signup.doiTemplateId.%s', 'int', 'signup.doiTemplateId', sub: 'templates'),
                ...$perLanguage('texts.%s.consent', 'textarea', 'texts.consent', 1000, 'consent'),
                ...$perLanguage('texts.%s.purpose', 'textarea', 'texts.purpose', 500),
                ...$perLanguage('texts.%s.topics', 'lines', 'texts.topics', 20),
                ...$pages,
                $f('signup.askTrackingConsent', 'bool', wide: true, sub: 'privacy'),
                $f('signup.storeIp', 'bool', wide: true),
                $f('signup.requestLifetimeDays', 'int'),
            ],
            'legal' => [
                $f('legal.profiles', 'checks', source: 'profiles', wide: true),
                $f('legal.imprintPid', 'page', sub: 'legalPages'),
                $f('legal.privacyPid', 'page'),
                $f('legal.disclosurePid', 'page'),
                $f('legal.processingAgreementDate', 'date', sub: 'proof'),
                $f('legal.listUnsubscribeSeenDate', 'date'),
                $f('legal.tracking', 'radio', source: 'tracking', wide: true),
                $f('legal.trackingVerifiedDate', 'date'),
            ],
            'design' => [
                $f('design.logo', 'file'),
                $f('design.logoDark', 'file'),
                $f('design.preset', 'select', source: 'presets'),
                $f('design.colorScheme', 'radio', source: 'colorScheme'),
                $f('design.footerNote', 'textarea', max: 500, wide: true),
            ],
            'texts' => [
                ...$perLanguage('texts.%s.intro', 'textarea', 'texts.intro', 1500),
                ...$perLanguage('texts.%s.reason', 'textarea', 'texts.reason', 500),
                ...$perLanguage('texts.%s.closing', 'textarea', 'texts.closing', 500),
                ...$perLanguage('texts.%s.footerNote', 'textarea', 'texts.footerNote', 500),
            ],
        ];
    }

    /**
     * What the settings hold now, without the fallbacks MasterData applies.
     *
     * @param array<string, list<Field>> $groups
     *
     * @return array<string, Value>
     */
    public function current(Site $site, array $groups): array
    {
        $settings = $this->siteSettingsService->getUncachedSettings($site);
        $values = [];
        foreach ($groups as $fields) {
            foreach ($fields as $field) {
                $identifier = MasterDataFactory::PREFIX . $field['key'];
                $values[$field['key']] = self::typed($field['type'], $settings->has($identifier) ? $settings->get($identifier) : null);
            }
        }

        return $values;
    }

    /**
     * A submitted form: every field with its value, and what is wrong with it.
     *
     * @param array<string, list<Field>> $groups
     * @param array<string, mixed> $submitted
     * @param array<string, Value> $current
     * @param array<string, array<array-key, string>> $choices source => value => label
     *
     * @return array{array<string, Value>, array<string, Problem>}
     */
    public function read(Site $site, array $groups, array $submitted, array $current, array $choices): array
    {
        $values = [];
        $problems = [];
        foreach ($groups as $fields) {
            foreach ($fields as $field) {
                $key = $field['key'];
                // A field the request does not carry keeps its value: only what was sent can change.
                $value = array_key_exists($key, $submitted) ? self::typed($field['type'], $submitted[$key]) : $current[$key];
                // Ticked in another order than the file lists them: not a change.
                if (is_array($value) && is_array($current[$key] ?? null) && self::sameSet($value, $current[$key])) {
                    $value = $current[$key];
                }
                $values[$key] = $value;
                $problem = $this->problem($site, $field, $value, $choices[$field['source']] ?? []);
                if ($problem !== null) {
                    $problems[$key] = $problem;
                }
            }
        }

        return [$values, $problems];
    }

    public static function id(string $key): string
    {
        return 'f-' . str_replace('.', '-', $key);
    }

    /**
     * @param array<string, string> $args
     *
     * @return Field
     */
    private static function field(string $key, string $type, string $label = '', array $args = [], string $source = '', int $max = 0, bool $wide = false, string $sub = ''): array
    {
        $max = $max ?: match ($type) {
            'text', 'email', 'url', 'file' => 255,
            default => 0,
        };

        return ['key' => $key, 'type' => $type, 'label' => $label ?: $key, 'args' => $args, 'source' => $source, 'max' => $max, 'wide' => $wide, 'sub' => $sub];
    }

    /**
     * @return Value
     */
    private static function typed(string $type, mixed $value): int|string|bool|array
    {
        return match ($type) {
            'int', 'page', 'selectInt' => max(0, Cast::int($value)),
            'bool' => Cast::bool($value ?? false),
            'checks' => array_values(array_unique(Cast::strings(is_array($value) ? $value : []))),
            'lines' => Cast::strings(is_array($value) ? $value : preg_split('/[\r\n]+/', Cast::string($value))),
            'textarea' => trim(str_replace(["\r\n", "\r"], "\n", Cast::string($value))),
            default => trim(Cast::string($value)),
        };
    }

    /**
     * @param Field $field
     * @param Value $value
     * @param array<array-key, string> $choices
     *
     * @return Problem|null
     */
    private function problem(Site $site, array $field, int|string|bool|array $value, array $choices): ?array
    {
        $is = static fn(string $id, int $max = 0): array => ['id' => $id, 'args' => $max > 0 ? ['max' => $max] : []];
        $isMail = static fn(string $address): bool => filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
        if (is_string($value) && $field['max'] > 0 && mb_strlen($value) > $field['max']) {
            return $is('tooLong', $field['max']);
        }
        if (is_array($value)) {
            if ($field['type'] === 'checks') {
                return array_any($value, static fn(string $item): bool => !isset($choices[$item])) ? $is('choice') : null;
            }
            if ($field['max'] > 0 && count($value) > $field['max']) {
                return $is('tooMany', $field['max']);
            }
            if ($field['key'] === 'brevo.testAddresses') {
                return array_all($value, $isMail) ? null : $is('email');
            }

            // Topics: "12: Product news".
            return array_all($value, static fn(string $line): bool => preg_match('/^\d+\s*:\s*\S/', $line) === 1) ? null : $is('topic');
        }
        if ($value === '' || $value === 0 || is_bool($value)) {
            return null;
        }

        if ($field['key'] === 'brevo.updateFormId') {
            return preg_match('/^[0-9a-z]{24}$/i', (string)$value) === 1 ? null : $is('formId');
        }

        return match ($field['type']) {
            'email' => $isMail((string)$value) ? null : $is('email'),
            'url' => preg_match('#^https://[^\s/]+\.[^\s]+$#', (string)$value) === 1 ? null : $is('url'),
            'date' => self::isDay((string)$value) ? null : $is('date'),
            'radio', 'select', 'selectInt' => isset($choices[(string)$value]) ? null : $is('choice'),
            'page' => $this->isPageOf($site, (int)$value) ? null : $is('page'),
            'file' => $this->logoProblem((string)$value),
            default => null,
        };
    }

    private static function isDay(string $value): bool
    {
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $day !== false && $day->format('Y-m-d') === $value;
    }

    private function isPageOf(Site $site, int $uid): bool
    {
        try {
            return $this->siteFinder->getSiteByPageId($uid)->getIdentifier() === $site->getIdentifier();
        } catch (SiteNotFoundException) {
            return false;
        }
    }

    /**
     * @return Problem|null
     */
    private function logoProblem(string $identifier): ?array
    {
        try {
            $file = $this->resourceFactory->getFileObjectFromCombinedIdentifier($identifier);
        } catch (\Throwable) {
            return ['id' => 'file', 'args' => []];
        }

        if ($file === null) {
            return ['id' => 'file', 'args' => []];
        }

        return in_array(strtolower($file->getExtension()), self::LOGO_TYPES, true) ? null : ['id' => 'fileType', 'args' => []];
    }

    /**
     * @param list<string> $a
     * @param list<string> $b
     */
    private static function sameSet(array $a, array $b): bool
    {
        sort($a);
        sort($b);

        return $a === $b;
    }
}
