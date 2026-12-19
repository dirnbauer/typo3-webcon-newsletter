<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Event;

use Psr\EventDispatcher\StoppableEventInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\CampaignPayload;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;

/** After the checks, before the call to Brevo: veto with a reason the editor reads. */
final class BeforeHandoverEvent implements StoppableEventInterface
{
    private string $reason = '';

    public function __construct(
        public readonly Issue $issue,
        public readonly CampaignPayload $payload,
    ) {}

    /**
     * @param string $reason text or label reference
     */
    public function veto(string $reason): void
    {
        $this->reason = $reason;
    }

    public function getReason(): string
    {
        return $this->reason;
    }

    public function isPropagationStopped(): bool
    {
        return $this->reason !== '';
    }
}
