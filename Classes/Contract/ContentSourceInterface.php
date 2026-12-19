<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Contract;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Domain\Dto\Candidate;
use Webconsulting\WebconNewsletter\Domain\Dto\IssueContext;
use Webconsulting\WebconNewsletter\Domain\Dto\SourceQuery;

/**
 * Turns a selection of step 2 into candidates. Implementing the interface registers the source.
 */
#[AutoconfigureTag('webcon_newsletter.content_source')]
interface ContentSourceInterface
{
    /** Stable key, used in presets and in tx_webconnewsletter_item.source. */
    public function getIdentifier(): string;

    /** Label reference for the group heading in step 2. */
    public function getLabel(): string;

    /** False hides the source, for example when its extension is not installed. */
    public function isAvailable(Site $site): bool;

    /**
     * @return list<Candidate> included and left-out records, each with its reason
     */
    public function collect(SourceQuery $query): array;

    /** Checks one stored item again before hand-over. Null means: no longer usable. */
    public function recheck(string $table, int $uid, IssueContext $context): ?Candidate;
}
