<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend\MasterData;

use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use Webconsulting\WebconNewsletter\Configuration\MasterDataFactory;

/** The newsletter checkbox of femanager's registration and profile: one form per site. */
readonly class FemanagerForm implements SignupFormProviderInterface
{
    public const string COLUMN = 'tx_webconnewsletter_subscribe';

    public function __construct(
        private MasterDataFactory $masterDataFactory,
    ) {}

    public function forms(Site $site): array
    {
        if (!ExtensionManagementUtility::isLoaded('femanager') || !isset($GLOBALS['TCA']['fe_users']['columns'][self::COLUMN])) {
            return [];
        }

        return [[
            'kind' => 'webcon_newsletter.masterdata:forms.kind.femanager',
            'title' => '',
            'where' => '',
            'listIds' => $this->masterDataFactory->forSite($site)->signup->femanagerListIds,
            'conflict' => false,
        ]];
    }
}
