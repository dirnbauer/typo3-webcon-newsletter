<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Support;

use Webconsulting\WebconNewsletter\Contract\PreflightCheckInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\CheckState;

/** A check as a project adds it: a class, nothing else. It breaks on an issue named "Break". */
final readonly class FixtureCheck implements PreflightCheckInterface
{
    public function getIdentifier(): string
    {
        return 'fixture-check';
    }

    public function getPosition(): int
    {
        return 5;
    }

    public function check(PreflightContext $context): PreflightResult
    {
        if ($context->issue->title === 'Break') {
            throw new \RuntimeException('Broken', 1766180197);
        }

        return new PreflightResult('fixture-check', CheckState::Passed, 'Fixture');
    }
}
