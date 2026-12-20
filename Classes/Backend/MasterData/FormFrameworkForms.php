<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend\MasterData;

use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * Form Framework forms on the site's pages, in a form plugin or in one of Desiderio's newsletter
 * elements, whose definition has the Brevo finisher with its double opt-in switched on.
 */
readonly class FormFrameworkForms implements SignupFormProviderInterface
{
    private const string FINISHER = 'BrevoContact';

    /** Desiderio's elements whose template prints the form below; no field of theirs names it. */
    public const array DESIDERIO_ELEMENTS = [
        'desiderio_footermega',
        'desiderio_footernewsletter',
        'desiderio_heroform',
        'desiderio_herostartup',
        'desiderio_newsletterinline',
        'desiderio_newslettersignup',
        'desiderio_waitlistsignup',
    ];
    public const string DESIDERIO_FORM = 'EXT:desiderio/Resources/Private/Forms/DesiderioNewsletter.form.yaml';

    public function __construct(
        private SiteContent $siteContent,
        private ResourceFactory $resourceFactory,
    ) {}

    public function forms(Site $site): array
    {
        $forms = [];
        foreach ($this->siteContent->elements($site, ['form_formframework', ...self::DESIDERIO_ELEMENTS]) as $row) {
            $identifier = $this->identifier($row);
            $definition = $this->definition($identifier);
            foreach (Cast::listOfMaps($definition['finishers'] ?? []) as $finisher) {
                $options = Cast::map($finisher['options'] ?? []);
                if (($finisher['identifier'] ?? '') === self::FINISHER && Cast::bool($options['doubleOptIn'] ?? false)) {
                    // Several elements of one page with the same form are one line.
                    $forms[Cast::string($row['pid']) . ' ' . $identifier] = [
                        'kind' => 'webcon_newsletter.masterdata:forms.kind.form',
                        'title' => Cast::string($definition['label'] ?? '') ?: $identifier,
                        'where' => Cast::string($row['pid']),
                        'listIds' => Cast::uids($options['listIds'] ?? []),
                        'conflict' => false,
                    ];
                }
            }
        }

        return array_values($forms);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function identifier(array $row): string
    {
        if ($row['CType'] !== 'form_formframework') {
            // The large footer prints its form only with a heading for it.
            return $row['CType'] === 'desiderio_footermega' && Cast::string($row['newsletter_label'] ?? '') === '' ? '' : self::DESIDERIO_FORM;
        }
        $flexForm = GeneralUtility::xml2array(Cast::string($row['pi_flexform']));

        return is_array($flexForm) ? Cast::string($flexForm['data']['sDEF']['lDEF']['settings.persistenceIdentifier']['vDEF'] ?? '') : '';
    }

    /**
     * @return array<string, mixed>
     */
    private function definition(string $identifier): array
    {
        try {
            if (str_starts_with($identifier, 'EXT:')) {
                $path = GeneralUtility::getFileAbsFileName($identifier);
                $content = $path !== '' && is_file($path) ? (string)file_get_contents($path) : '';
            } else {
                $content = $identifier === '' ? '' : (string)$this->resourceFactory->getFileObjectFromCombinedIdentifier($identifier)?->getContents();
            }

            return Cast::map(Yaml::parse($content));
        } catch (\Throwable) {
            return [];
        }
    }
}
