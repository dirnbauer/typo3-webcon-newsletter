<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight;

use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Webconsulting\WebconNewsletter\Contract\PreflightRunnerInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightReport;
use Webconsulting\WebconNewsletter\Domain\Enum\PreflightStage;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;

/** Placeholder of package 0, replaced by the package that owns this file. */
#[AsAlias(PreflightRunnerInterface::class)]
readonly class PreflightRunner implements PreflightRunnerInterface
{
    public function run(Issue $issue, PreflightStage $stage = PreflightStage::Checks): PreflightReport
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }
}
