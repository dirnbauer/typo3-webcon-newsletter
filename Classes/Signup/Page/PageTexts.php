<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup\Page;

use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Configuration\MasterData;
use Webconsulting\WebconNewsletter\Configuration\TextPlaceholders;
use Webconsulting\WebconNewsletter\Domain\Enum\StatusPage;
use Webconsulting\WebconNewsletter\Support\Cast;

/** The shipped texts of the status pages, in the languages of the standard texts. */
readonly class PageTexts
{
    private const string FOLDER = __DIR__ . '/../../../Resources/Private/Seed/SignupPages/';

    public function has(string $languageCode): bool
    {
        return in_array($languageCode, MasterData::LANGUAGES, true);
    }

    /**
     * @return array<string, mixed> "parent", "contact" and one tree of texts per status
     */
    public function forLanguage(Site $site, string $languageCode): array
    {
        $file = self::FOLDER . ($this->has($languageCode) ? $languageCode : 'en') . '.yaml';
        $siteName = Cast::string($site->getConfiguration()['websiteTitle'] ?? '') ?: $site->getBase()->getHost();

        return Cast::map(self::fill(Yaml::parseFile($file), $siteName));
    }

    /**
     * @param array<string, mixed> $texts from forLanguage()
     *
     * @return array<string, mixed>
     */
    public static function of(array $texts, StatusPage $statusPage): array
    {
        return Cast::map($texts[$statusPage->value] ?? []);
    }

    private static function fill(mixed $value, string $siteName): mixed
    {
        return match (true) {
            is_array($value) => array_map(static fn(mixed $item): mixed => self::fill($item, $siteName), $value),
            is_string($value) => TextPlaceholders::fill($value, ['siteName' => $siteName]),
            default => $value,
        };
    }
}
