<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Contract;

use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Domain\Dto\Candidate;
use Webconsulting\WebconNewsletter\Domain\Dto\CollectionResult;
use Webconsulting\WebconNewsletter\Domain\Dto\SourcePreset;
use Webconsulting\WebconNewsletter\Domain\Dto\SourceSelection;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Model\IssueItem;

/** "Collect" of step 2: asks every source, removes duplicates, marks what was already sent. */
interface CollectorInterface
{
    /**
     * @param list<SourceSelection> $selections
     */
    public function collect(Issue $issue, array $selections): CollectionResult;

    /** One stored item as it is today. Null means: its record is no longer usable. */
    public function recheck(Issue $issue, IssueItem $item): ?Candidate;

    /**
     * Why a preset cannot be used, as label reference, or null when it can: unknown source, or
     * every page it names is gone.
     */
    public function presetProblem(Site $site, SourcePreset $preset): ?string;

    /**
     * The sources of a site, for the groups of step 2.
     *
     * @return list<ContentSourceInterface>
     */
    public function sources(Site $site): array;
}
