<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Event;

use Webconsulting\WebconNewsletter\Domain\Dto\CampaignReference;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;

/** After Brevo has the campaign as a draft: react, for example notify a channel. */
final readonly class AfterHandoverEvent
{
    public function __construct(
        public Issue $issue,
        public CampaignReference $campaign,
        public bool $isLive,
    ) {}
}
