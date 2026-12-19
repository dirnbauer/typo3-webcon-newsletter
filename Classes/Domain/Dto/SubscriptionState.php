<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

use Webconsulting\WebconNewsletter\Domain\Enum\SubscriptionStateName;

final readonly class SubscriptionState
{
    /**
     * @param list<int> $listIds the site's lists the address is subscribed to
     */
    public function __construct(
        public SubscriptionStateName $name,
        public array $listIds,
        public \DateTimeImmutable $checkedAt,
    ) {}
}
