<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

final readonly class CampaignReference
{
    /**
     * @param list<int> $listIds needed to schedule: Brevo wants the recipients again with "scheduledAt"
     * @param list<int> $segmentIds
     * @param list<int> $exclusionListIds
     */
    public function __construct(
        public int $id,
        public array $listIds = [],
        public array $segmentIds = [],
        public array $exclusionListIds = [],
    ) {}
}
