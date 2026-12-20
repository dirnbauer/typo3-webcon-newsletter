<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup\Powermail;

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use Webconsulting\WebconNewsletter\Backend\MasterData\SignupFormProviderInterface;
use Webconsulting\WebconNewsletter\Support\Cast;

/** The Powermail plugins with the newsletter switched on, for the list in the master data. */
readonly class PowermailForms implements SignupFormProviderInterface
{
    public function __construct(
        private ConnectionPool $connectionPool,
        private SiteFinder $siteFinder,
    ) {}

    public function forms(Site $site): array
    {
        $query = $this->connectionPool->getQueryBuilderForTable('tt_content');
        $rows = $query->select('uid', 'pid', 'header', 'pi_flexform')->from('tt_content')->where(
            $query->expr()->eq('CType', $query->createNamedParameter('powermail_pi1')),
            $query->expr()->eq('t3ver_wsid', 0),
        )->orderBy('pid')->addOrderBy('sorting')->executeQuery()->fetchAllAssociative();
        $forms = [];
        foreach ($rows as $row) {
            $options = PluginOptions::fromFlexForm($row['pi_flexform']);
            $pid = Cast::int($row['pid']);
            if (!$options->enabled || !$this->isOn($site, $pid)) {
                continue;
            }
            $forms[] = [
                'kind' => 'webcon_newsletter.masterdata:forms.kind.powermail',
                'title' => Cast::string($row['header']),
                'where' => (string)$pid,
                'listIds' => $options->listId > 0 ? [$options->listId] : [],
                'conflict' => $options->isConfiguredTwice(),
            ];
        }

        return $forms;
    }

    private function isOn(Site $site, int $pid): bool
    {
        try {
            return $this->siteFinder->getSiteByPageId($pid)->getIdentifier() === $site->getIdentifier();
        } catch (SiteNotFoundException) {
            return false;
        }
    }
}
