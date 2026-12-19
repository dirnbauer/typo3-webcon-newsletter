<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Handover;

use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Webconsulting\WebconNewsletter\Contract\HandoverServiceInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\TestResult;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;

/** Placeholder of package 0, replaced by the package that owns this file. */
#[AsAlias(HandoverServiceInterface::class)]
readonly class HandoverService implements HandoverServiceInterface
{
    public function approvalProblem(Issue $issue, int $user): ?string
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }

    public function approve(Issue $issue, int $user): Issue
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }

    public function sendTest(Issue $issue, array $addresses, int $user): TestResult
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }

    public function handOver(Issue $issue, int $user): Issue
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }

    public function schedule(Issue $issue, int $user): Issue
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }

    public function cancelSchedule(Issue $issue, int $user): Issue
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }

    public function lookUp(Issue $issue, int $user): Issue
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }

    public function synchronise(Issue $issue): Issue
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }

    public function campaignUrl(Issue $issue): ?string
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }
}
