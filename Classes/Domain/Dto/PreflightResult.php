<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

use Webconsulting\WebconNewsletter\Domain\Enum\CheckState;
use Webconsulting\WebconNewsletter\Domain\Enum\FixTarget;

final readonly class PreflightResult
{
    /**
     * @param string $check identifier of the check
     * @param string $message one sentence as label reference ("webcon_newsletter.preflight:…")
     * @param array<string|int, string|int> $arguments ICU arguments of the sentence
     * @param list<string> $details what exactly: URLs, titles, field names. Plain text, already readable
     */
    public function __construct(
        public string $check,
        public CheckState $state,
        public string $message,
        public array $arguments = [],
        public FixTarget $fix = FixTarget::None,
        public array $details = [],
    ) {}

    public function isBlocking(): bool
    {
        return $this->state === CheckState::Blocking;
    }
}
