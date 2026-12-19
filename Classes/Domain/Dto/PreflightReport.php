<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

use Webconsulting\WebconNewsletter\Domain\Enum\CheckState;

final readonly class PreflightReport
{
    /**
     * @param list<PreflightResult> $results in the order of the checks
     */
    public function __construct(
        public array $results,
        public \DateTimeImmutable $checkedAt,
    ) {}

    public function isBlocked(): bool
    {
        return $this->blocking() !== [];
    }

    /**
     * @return list<PreflightResult>
     */
    public function blocking(): array
    {
        return $this->withState(CheckState::Blocking);
    }

    /**
     * @return list<PreflightResult>
     */
    public function warnings(): array
    {
        return $this->withState(CheckState::Warning);
    }

    /**
     * @return list<PreflightResult>
     */
    public function withState(CheckState $state): array
    {
        return array_values(array_filter($this->results, static fn(PreflightResult $result): bool => $result->state === $state));
    }
}
