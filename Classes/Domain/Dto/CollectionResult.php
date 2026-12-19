<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

/** What step 2 shows after "Collect". */
final readonly class CollectionResult
{
    /**
     * @param list<Candidate> $included in sending order
     * @param list<Candidate> $leftOut each with its reason
     */
    public function __construct(
        public array $included,
        public array $leftOut,
    ) {}
}
