<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

/** Brevo's answer to a test send. The addresses are shown once and never stored. */
final readonly class TestResult
{
    /**
     * @param list<string> $sent
     * @param list<string> $blocked Brevo's "blackListedEmails"
     * @param list<string> $unknown Brevo's "unexistingEmails"
     * @param list<string> $withoutList Brevo's "withoutListEmails"
     * @param bool $dryRun nothing was sent to Brevo
     */
    public function __construct(
        public array $sent = [],
        public array $blocked = [],
        public array $unknown = [],
        public array $withoutList = [],
        public bool $dryRun = false,
    ) {}

    public function isSuccess(): bool
    {
        return $this->blocked === [] && $this->unknown === [] && $this->withoutList === [];
    }
}
