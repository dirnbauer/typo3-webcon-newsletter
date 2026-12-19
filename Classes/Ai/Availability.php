<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Ai;

use Netresearch\NrLlm\Service\Feature\CompletionServiceInterface;
use Netresearch\NrLlm\Service\LlmServiceManagerInterface;

/**
 * Whether drafts can be offered. Both services belong to EXT:nr_llm, which is optional: without it
 * the container leaves them out.
 */
readonly class Availability
{
    public function __construct(
        private ?LlmServiceManagerInterface $manager = null,
        private ?CompletionServiceInterface $completion = null,
    ) {}

    public function isAvailable(): bool
    {
        return $this->completion() !== null;
    }

    /** Null without EXT:nr_llm, and as long as it has no provider that can answer. */
    public function completion(): ?CompletionServiceInterface
    {
        try {
            return $this->manager?->hasAvailableProvider() === true ? $this->completion : null;
        } catch (\Throwable) {
            // A provider that is set up wrongly hides the buttons, not the wizard.
            return null;
        }
    }
}
