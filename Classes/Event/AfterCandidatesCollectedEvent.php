<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Event;

use Webconsulting\WebconNewsletter\Domain\Dto\Candidate;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;

/** After all sources ran: add, remove or reorder candidates. */
final class AfterCandidatesCollectedEvent
{
    /**
     * @param list<Candidate> $candidates included and left out
     */
    public function __construct(
        public readonly Issue $issue,
        private array $candidates,
    ) {}

    /**
     * @return list<Candidate>
     */
    public function getCandidates(): array
    {
        return $this->candidates;
    }

    /**
     * @param list<Candidate> $candidates
     */
    public function setCandidates(array $candidates): void
    {
        $this->candidates = $candidates;
    }
}
