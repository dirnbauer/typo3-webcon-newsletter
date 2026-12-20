<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

final readonly class CampaignPayload
{
    /**
     * @param list<int> $listIds
     * @param list<int> $segmentIds
     * @param list<int> $exclusionListIds
     * @param string $updateFormId the form behind "{{ update_profile }}", empty when the mail has no such link
     * @param string $tag the issue's handover_uuid: how a campaign is found again
     */
    public function __construct(
        public string $name,
        public int $senderId,
        public string $subject,
        public string $htmlContent,
        public string $previewText,
        public string $replyTo,
        public array $listIds,
        public array $segmentIds,
        public array $exclusionListIds,
        public string $tag,
        public bool $mirrorActive = true,
        public string $updateFormId = '',
    ) {}
}
