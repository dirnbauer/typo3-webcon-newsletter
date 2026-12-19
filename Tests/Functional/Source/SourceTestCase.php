<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Source;

use Webconsulting\WebconNewsletter\Contract\CollectorInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\Candidate;
use Webconsulting\WebconNewsletter\Domain\Dto\CollectionResult;
use Webconsulting\WebconNewsletter\Domain\Dto\SourceSelection;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Tests\Functional\NewsletterTestCase;

/** An issue of 15 January 2027 that is sent at nine, and helpers for pages and news. */
abstract class SourceTestCase extends NewsletterTestCase
{
    protected array $coreExtensionsToLoad = ['extbase', 'fluid', 'frontend', 'workspaces', 'seo'];

    /**
     * @param array<string, mixed> $fields
     */
    protected function page(int $uid, array $fields = []): int
    {
        $this->insert('pages', $uid, ['pid' => 1, 'doktype' => 1, 'title' => 'Page ' . $uid, 'slug' => '/page-' . $uid, 'abstract' => 'About ' . $uid, 'sorting' => $uid, 'crdate' => self::at('2027-01-10'), ...$fields]);

        return $uid;
    }

    /**
     * @param array<string, mixed> $fields
     */
    protected function insert(string $table, int $uid, array $fields): void
    {
        $this->getConnectionPool()->getConnectionForTable($table)->insert($table, ['uid' => $uid, ...$fields]);
    }

    protected function collect(Issue $issue, SourceSelection ...$selections): CollectionResult
    {
        return $this->get(CollectorInterface::class)->collect($issue, array_values($selections));
    }

    protected static function at(string $time): int
    {
        return (new \DateTimeImmutable($time))->getTimestamp();
    }

    /**
     * @param list<Candidate> $candidates
     *
     * @return list<int>
     */
    protected static function uids(array $candidates): array
    {
        return array_map(static fn(Candidate $candidate): int => $candidate->uid, $candidates);
    }

    /**
     * @return array<int, string|null>
     */
    protected static function reasons(CollectionResult $result): array
    {
        $reasons = [];
        foreach ([...$result->included, ...$result->leftOut] as $candidate) {
            $reasons[$candidate->uid] = $candidate->leftOutReason?->value;
        }

        return $reasons;
    }
}
