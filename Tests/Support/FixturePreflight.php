<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Support;

use Webconsulting\WebconNewsletter\Contract\PreflightRunnerInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightReport;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\CheckState;
use Webconsulting\WebconNewsletter\Domain\Enum\PreflightStage;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;

final class FixturePreflight implements PreflightRunnerInterface
{
    public bool $blocks = false;

    /** @var list<PreflightStage> */
    public array $stages = [];

    public function run(Issue $issue, PreflightStage $stage = PreflightStage::Checks): PreflightReport
    {
        $this->stages[] = $stage;

        return new PreflightReport([new PreflightResult('fixture', $this->blocks ? CheckState::Blocking : CheckState::Passed, 'Fixture')], new \DateTimeImmutable());
    }
}
