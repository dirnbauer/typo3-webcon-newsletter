<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

use Webconsulting\WebconNewsletter\Support\Cast;

/** Brevo's "globalStats". Opens and clicks mean something only when tracking is on. */
final readonly class CampaignStatistics
{
    public function __construct(
        public int $delivered = 0,
        public int $hardBounces = 0,
        public int $softBounces = 0,
        public int $unsubscriptions = 0,
        public int $complaints = 0,
        public int $uniqueViews = 0,
        public int $uniqueClicks = 0,
        public int $appleMppOpens = 0,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            delivered: Cast::int($data['delivered'] ?? 0),
            hardBounces: Cast::int($data['hardBounces'] ?? 0),
            softBounces: Cast::int($data['softBounces'] ?? 0),
            unsubscriptions: Cast::int($data['unsubscriptions'] ?? 0),
            complaints: Cast::int($data['complaints'] ?? 0),
            uniqueViews: Cast::int($data['uniqueViews'] ?? 0),
            uniqueClicks: Cast::int($data['uniqueClicks'] ?? 0),
            appleMppOpens: Cast::int($data['appleMppOpens'] ?? 0),
        );
    }

    /**
     * @return array<string, int>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
