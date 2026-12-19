<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Source;

use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Contract\CollectorInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\Candidate;
use Webconsulting\WebconNewsletter\Domain\Dto\CollectionResult;
use Webconsulting\WebconNewsletter\Domain\Dto\SourcePreset;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Model\IssueItem;

/** Placeholder of package 0, replaced by the package that owns this file. */
#[AsAlias(CollectorInterface::class)]
readonly class Collector implements CollectorInterface
{
    public function collect(Issue $issue, array $selections): CollectionResult
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }

    public function recheck(Issue $issue, IssueItem $item): ?Candidate
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }

    public function presetProblem(Site $site, SourcePreset $preset): ?string
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }

    public function sources(Site $site): array
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }
}
