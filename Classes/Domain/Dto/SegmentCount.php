<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

final readonly class SegmentCount
{
    /**
     * @param int|null $contacts null while Brevo is still counting or cannot say
     * @param string $status "computed", "inProgress" or "unavailable"
     */
    public function __construct(
        public int $segmentId,
        public ?int $contacts,
        public string $status,
    ) {}
}
