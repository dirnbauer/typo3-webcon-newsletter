<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Configuration;

use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Extbase\Configuration\BackendConfigurationManager;
use Webconsulting\WebconNewsletter\Domain\Dto\SourcePreset;
use Webconsulting\WebconNewsletter\Domain\Dto\SourceSelection;
use Webconsulting\WebconNewsletter\Domain\Enum\AgeDirection;
use Webconsulting\WebconNewsletter\Domain\Enum\SourceMode;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * The presets a site defines in TypoScript: plugin.tx_webconnewsletter.settings.presets.
 *
 * The backend evaluates the TypoScript of the site's root page, its sets and templates included, the
 * way Extbase's backend modules do. The request handed over is one of its own, so the result does
 * not depend on the page or module the editor comes from.
 */
readonly class PresetReader
{
    private const array KNOWN_KEYS = ['label', 'source', 'mode', 'uids', 'depth', 'age', 'direction'];

    public function __construct(
        private BackendConfigurationManager $configurationManager,
    ) {}

    /**
     * @return list<SourcePreset> in the order of the TypoScript
     */
    public function forSite(Site $site): array
    {
        $setup = $this->configurationManager->getTypoScriptSetup($this->request($site));
        $presets = Cast::map(Cast::map(Cast::map(Cast::map($setup['plugin.'] ?? [])['tx_webconnewsletter.'] ?? [])['settings.'] ?? [])['presets.'] ?? []);

        $result = [];
        foreach ($presets as $key => $preset) {
            if (is_array($preset) && str_ends_with($key, '.')) {
                $result[] = self::fromTypoScript(substr($key, 0, -1), Cast::map($preset));
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $preset
     */
    public static function fromTypoScript(string $key, array $preset): SourcePreset
    {
        $values = array_map(static fn(mixed $value): string => trim(Cast::string($value)), array_filter($preset, static fn(mixed $value): bool => !is_array($value)));
        $label = $values['label'] ?? '';
        $age = $values['age'] ?? '';

        return new SourcePreset($key, $label === '' ? $key : $label, new SourceSelection(
            source: $values['source'] ?? '',
            mode: SourceMode::tryFrom($values['mode'] ?? '') ?? SourceMode::Fixed,
            uids: Cast::uids($values['uids'] ?? ''),
            depth: max(0, Cast::int($values['depth'] ?? 1, 1)),
            ageDays: $age === '' ? null : max(0, Cast::int($age)),
            direction: AgeDirection::tryFrom($values['direction'] ?? '') ?? AgeDirection::Newer,
            preset: $key,
            options: array_diff_key($values, array_flip(self::KNOWN_KEYS)),
        ));
    }

    private function request(Site $site): ServerRequest
    {
        $base = $site->getBase();
        $request = (new ServerRequest($base, 'GET'))
            ->withQueryParams(['id' => $site->getRootPageId()])
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('site', $site)
            ->withAttribute('language', $site->getDefaultLanguage());

        return $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
    }
}
