<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Contract;

use Webconsulting\WebconNewsletter\Domain\Dto\PreflightReport;
use Webconsulting\WebconNewsletter\Domain\Enum\PreflightStage;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;

interface PreflightRunnerInterface
{
    /** Renders the issue and runs every check on it. Changes nothing. */
    public function run(Issue $issue, PreflightStage $stage = PreflightStage::Checks): PreflightReport;
}
