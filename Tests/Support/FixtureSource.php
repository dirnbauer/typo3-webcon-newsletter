<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Support;

use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Contract\ContentSourceInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\Candidate;
use Webconsulting\WebconNewsletter\Domain\Dto\IssueContext;
use Webconsulting\WebconNewsletter\Domain\Dto\SourceQuery;

/** A source as another extension adds it: a class, nothing else. */
final readonly class FixtureSource implements ContentSourceInterface
{
    public function getIdentifier(): string
    {
        return 'fixture';
    }

    public function getLabel(): string
    {
        return 'Fixture';
    }

    public function isAvailable(Site $site): bool
    {
        return true;
    }

    public function collect(SourceQuery $query): array
    {
        return [new Candidate('fixture', 'fixture', $query->uids[0], $query->options['colour'] ?? '', url: 'https://example.org/')];
    }

    public function recheck(string $table, int $uid, IssueContext $context): ?Candidate
    {
        return null;
    }
}
