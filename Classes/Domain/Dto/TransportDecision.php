<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

use Webconsulting\WebconNewsletter\Domain\Enum\TransportName;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportReason;

/** Which transport a site uses, and why. The banner of the modules shows both. */
final readonly class TransportDecision
{
    public function __construct(
        public TransportName $transport,
        public TransportReason $reason,
    ) {}

    public function isLive(): bool
    {
        return $this->transport === TransportName::Brevo;
    }
}
