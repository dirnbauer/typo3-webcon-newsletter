<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Event;

use Webconsulting\WebconNewsletter\Domain\Dto\EmailDocument;

/** Before Fluid renders the mail: change the variables given to the template. */
final class BeforeIssueRenderedEvent
{
    /**
     * @param array<string, mixed> $variables
     */
    public function __construct(
        public readonly EmailDocument $document,
        private array $variables,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function getVariables(): array
    {
        return $this->variables;
    }

    public function setVariable(string $name, mixed $value): void
    {
        $this->variables[$name] = $value;
    }
}
