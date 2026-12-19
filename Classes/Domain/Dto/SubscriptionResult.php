<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

use Webconsulting\WebconNewsletter\Domain\Enum\StatusPage;
use Webconsulting\WebconNewsletter\Domain\Enum\SubscriptionOutcome;
use Webconsulting\WebconNewsletter\Domain\ErrorCode;

/**
 * The answer to a request or a withdrawal.
 *
 * A form redirects to "statusPage" and looks at nothing else, unless "statusPage" is null: then the
 * error belongs to a field (address or consent). "outcome" is for logs and the backend.
 */
final readonly class SubscriptionResult
{
    public function __construct(
        public SubscriptionOutcome $outcome,
        public ?StatusPage $statusPage,
        public ?ErrorCode $errorCode = null,
        public int $consentUid = 0,
    ) {}
}
