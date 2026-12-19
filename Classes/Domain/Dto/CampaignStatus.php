<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

use Webconsulting\WebconNewsletter\Domain\Enum\CampaignState;

final readonly class CampaignStatus
{
    public function __construct(
        public CampaignState $state,
        public ?\DateTimeImmutable $sentAt = null,
        public ?CampaignStatistics $statistics = null,
    ) {}
}
