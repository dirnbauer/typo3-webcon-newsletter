<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Contract;

use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Domain\Dto\TransportDecision;

/** The one place that decides whether an installation talks to Brevo. */
interface TransportFactoryInterface
{
    public function forSite(Site $site): NewsletterTransportInterface;

    /** The same decision without creating anything, for banners and checks. */
    public function decide(Site $site): TransportDecision;
}
