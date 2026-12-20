<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup\Powermail;

use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Backend\MasterData\SignupFormProviderInterface;
use Webconsulting\WebconNewsletter\Backend\MasterData\SiteContent;
use Webconsulting\WebconNewsletter\Support\Cast;

/** The Powermail plugins with the newsletter switched on, for the list in the master data. */
readonly class PowermailForms implements SignupFormProviderInterface
{
    public function __construct(
        private SiteContent $siteContent,
    ) {}

    public function forms(Site $site): array
    {
        $forms = [];
        foreach ($this->siteContent->elements($site, ['powermail_pi1']) as $row) {
            $options = PluginOptions::fromFlexForm($row['pi_flexform']);
            if (!$options->enabled) {
                continue;
            }
            $forms[] = [
                'kind' => 'webcon_newsletter.masterdata:forms.kind.powermail',
                'title' => Cast::string($row['header']),
                'where' => Cast::string($row['pid']),
                'listIds' => $options->listId > 0 ? [$options->listId] : [],
                'conflict' => $options->isConfiguredTwice(),
            ];
        }

        return $forms;
    }
}
