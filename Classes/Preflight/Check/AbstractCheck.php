<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight\Check;

use Webconsulting\WebconNewsletter\Contract\PreflightCheckInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\CheckState;
use Webconsulting\WebconNewsletter\Domain\Enum\FixTarget;

/** The shipped checks: their sentences are in preflight.xlf. */
abstract readonly class AbstractCheck implements PreflightCheckInterface
{
    /**
     * @param array<string|int, string|int> $arguments
     */
    protected function passed(string $label, array $arguments = []): PreflightResult
    {
        return $this->result(CheckState::Passed, $label, FixTarget::None, $arguments, []);
    }

    /**
     * @param array<string|int, string|int> $arguments
     * @param list<string> $details
     */
    protected function warned(string $label, FixTarget $fix, array $arguments = [], array $details = []): PreflightResult
    {
        return $this->result(CheckState::Warning, $label, $fix, $arguments, $details);
    }

    /**
     * @param array<string|int, string|int> $arguments
     * @param list<string> $details
     */
    protected function blocked(string $label, FixTarget $fix, array $arguments = [], array $details = []): PreflightResult
    {
        return $this->result(CheckState::Blocking, $label, $fix, $arguments, $details);
    }

    /**
     * @param array<string|int, string|int> $arguments
     * @param list<string> $details
     */
    private function result(CheckState $state, string $label, FixTarget $fix, array $arguments, array $details): PreflightResult
    {
        return new PreflightResult($this->getIdentifier(), $state, 'webcon_newsletter.preflight:' . $label, $arguments, $fix, $details);
    }
}
