<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Backend;

use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Backend\MasterData\SignupFormProviderInterface;

/** Two forms: one ready, one that also confirms by itself. */
final class MasterDataFixtureForms implements SignupFormProviderInterface
{
    public function forms(Site $site): array
    {
        return [
            ['kind' => 'webcon_newsletter.masterdata:forms.kind.form', 'title' => 'Fixture sign-up', 'where' => '3', 'listIds' => [2], 'conflict' => false],
            ['kind' => 'webcon_newsletter.masterdata:forms.kind.powermail', 'title' => 'Fixture twice', 'where' => '4', 'listIds' => [], 'conflict' => true],
        ];
    }
}
