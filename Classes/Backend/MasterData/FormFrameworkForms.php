<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend\MasterData;

use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * Form Framework forms placed on the site's pages whose definition has the Brevo finisher with its
 * double opt-in switched on.
 */
readonly class FormFrameworkForms implements SignupFormProviderInterface
{
    private const string FINISHER = 'BrevoContact';

    public function __construct(
        private ConnectionPool $connectionPool,
        private SiteFinder $siteFinder,
        private ResourceFactory $resourceFactory,
    ) {}

    public function forms(Site $site): array
    {
        $rows = $this->connectionPool->getConnectionForTable('tt_content')
            ->select(['uid', 'pid', 'pi_flexform'], 'tt_content', ['CType' => 'form_formframework', 'deleted' => 0, 'hidden' => 0, 'sys_language_uid' => 0], [], ['pid' => 'ASC'])
            ->fetchAllAssociative();
        $forms = [];
        foreach ($rows as $row) {
            $pid = Cast::int($row['pid']);
            try {
                if ($this->siteFinder->getSiteByPageId($pid)->getIdentifier() !== $site->getIdentifier()) {
                    continue;
                }
            } catch (SiteNotFoundException) {
                continue;
            }
            $flexForm = GeneralUtility::xml2array(Cast::string($row['pi_flexform']));
            $identifier = is_array($flexForm) ? Cast::string($flexForm['data']['sDEF']['lDEF']['settings.persistenceIdentifier']['vDEF'] ?? '') : '';
            $definition = $this->definition($identifier);
            foreach (Cast::listOfMaps($definition['finishers'] ?? []) as $finisher) {
                $options = Cast::map($finisher['options'] ?? []);
                if (($finisher['identifier'] ?? '') === self::FINISHER && Cast::bool($options['doubleOptIn'] ?? false)) {
                    $forms[] = [
                        'kind' => 'webcon_newsletter.masterdata:forms.kind.form',
                        'title' => Cast::string($definition['label'] ?? '') ?: $identifier,
                        'where' => (string)$pid,
                        'listIds' => Cast::uids($options['listIds'] ?? []),
                        'conflict' => false,
                    ];
                }
            }
        }

        return $forms;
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
