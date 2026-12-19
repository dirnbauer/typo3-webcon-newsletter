<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend\MasterData;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Names the forms of one kind that send sign-ups to the newsletter, for the read-only list in the
 * master data. Implementing the interface registers a provider.
 *
 * @phpstan-type SignupForm array{kind: string, title: string, where: string, listIds: list<int>, conflict: bool}
 */
#[AutoconfigureTag('webcon_newsletter.signup_forms')]
interface SignupFormProviderInterface
{
    /**
     * "kind" is a label reference, "where" plain text such as "Page 716". An empty "listIds" means
     * the site's default list. "conflict": the form also runs a confirmation of its own.
     *
     * @return list<SignupForm>
     */
    public function forms(Site $site): array;
}
