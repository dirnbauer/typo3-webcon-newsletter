<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Source;

use PHPUnit\Framework\Attributes\Test;
use Webconsulting\WebconNewsletter\Contract\CollectorInterface;
use Webconsulting\WebconNewsletter\Contract\ContentSourceInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\SourcePreset;
use Webconsulting\WebconNewsletter\Domain\Dto\SourceSelection;
use Webconsulting\WebconNewsletter\Domain\Enum\LeftOutReason;
use Webconsulting\WebconNewsletter\Domain\Enum\SourceMode;
use Webconsulting\WebconNewsletter\Domain\Repository\ItemRepository;

final class CollectorTest extends SourceTestCase
{
    #[Test]
    public function aSourceIsThereBecauseItImplementsTheInterface(): void
    {
        $identifiers = array_map(static fn(ContentSourceInterface $source): string => $source->getIdentifier(), $this->get(CollectorInterface::class)->sources($this->site()));

        self::assertSame(['pages', 'fixture'], $identifiers, 'news is not installed here');
    }

    #[Test]
    public function aPresetHandsItsOwnKeysToTheSource(): void
    {
        $result = $this->collect($this->createIssue(), new SourceSelection('fixture', SourceMode::Fixed, [7], preset: 'mine', options: ['colour' => 'blue']));

        self::assertSame('blue', $result->included[0]->title);
        self::assertSame('preset:mine', $result->included[0]->origin);
    }

    #[Test]
    public function aRecordFoundTwiceIsIncludedOnce(): void
    {
        $this->page(20);
        $this->page(21, ['pid' => 20]);
        $this->page(22, ['pid' => 20, 'hidden' => 1]);

        $result = $this->collect(
            $this->createIssue(),
            new SourceSelection('pages', SourceMode::Fixed, [21, 22]),
            new SourceSelection('pages', SourceMode::Container, [20]),
            new SourceSelection('unknown', SourceMode::Fixed, [1]),
        );

        self::assertSame([21], self::uids($result->included));
        self::assertSame('fixed', $result->included[0]->origin);
        self::assertSame([22, 21], self::uids($result->leftOut));
        self::assertSame(LeftOutReason::Duplicate, $result->leftOut[1]->leftOutReason);
        self::assertSame('node:20', $result->leftOut[1]->origin);
    }

    #[Test]
    public function aRecordOfASentIssueIsMarkedAndUnchecked(): void
    {
        $this->page(21);
        $this->page(22);
        $this->page(121, ['sys_language_uid' => 1, 'l10n_parent' => 21]);
        $selection = new SourceSelection('pages', SourceMode::Fixed, [21, 22]);
        $items = $this->get(ItemRepository::class);
        foreach (['2026-11-15' => 'sent', '2026-12-15' => 'sent', '2026-12-16' => 'draft'] as $date => $state) {
            $earlier = $this->createIssue(['title' => 'Issue ' . $date, 'issue_date' => new \DateTimeImmutable($date)]);
            // Page 22 was found, but not sent.
            $items->saveCandidates($earlier, $this->collect($earlier, $selection)->included, ['pages:22'], 1);
            $this->getConnectionPool()->getConnectionForTable('tx_webconnewsletter_issue')->update('tx_webconnewsletter_issue', ['state' => $state], ['uid' => $earlier->uid]);
        }

        [$first, $second] = $this->collect($this->createIssue(['title' => 'New']), $selection)->included;

        self::assertSame('Issue 2026-12-15', $first->earlierUse?->issueTitle);
        self::assertSame('2026-12-15', $first->earlierUse->issueDate->format('Y-m-d'));
        self::assertFalse($first->isCheckedByDefault());
        self::assertTrue($second->isCheckedByDefault());
        $german = $this->collect($this->createIssue(['title' => 'Deutsch', 'sys_language_uid' => 1]), $selection)->included;
        self::assertNull($german[0]->earlierUse, 'the readers of another language have not seen it');
    }

    #[Test]
    public function aStoredItemIsCheckedAgain(): void
    {
        $this->page(21);
        $this->page(22);
        $this->page(23);
        $issue = $this->createIssue();
        $collector = $this->get(CollectorInterface::class);
        $items = $this->get(ItemRepository::class)->saveCandidates($issue, $this->collect($issue, new SourceSelection('pages', SourceMode::Fixed, [21, 22, 23]))->included, [], 1);
        $pages = $this->getConnectionPool()->getConnectionForTable('pages');
        $pages->update('pages', ['hidden' => 1], ['uid' => 22]);
        $pages->update('pages', ['deleted' => 1], ['uid' => 23]);

        self::assertTrue($collector->recheck($issue, $items[0])?->isIncluded());
        self::assertSame(LeftOutReason::Hidden, $collector->recheck($issue, $items[1])?->leftOutReason);
        self::assertNull($collector->recheck($issue, $items[2]));
    }

    #[Test]
    public function aPresetSaysWhyItCannotBeUsed(): void
    {
        $this->page(21);
        $this->page(22, ['deleted' => 1]);
        $problem = fn(string $source, SourceMode $mode, int ...$uids): ?string => $this->get(CollectorInterface::class)
            ->presetProblem($this->site(), new SourcePreset('p', 'P', new SourceSelection($source, $mode, array_values($uids))));

        self::assertNull($problem('pages', SourceMode::Container, 21, 22));
        self::assertNull($problem('pages', SourceMode::Fixed, 21));
        self::assertSame('webcon_newsletter.sources:preset.pagesGone', $problem('pages', SourceMode::Container, 22));
        self::assertSame('webcon_newsletter.sources:preset.recordsGone', $problem('pages', SourceMode::Fixed, 22));
        self::assertSame('webcon_newsletter.sources:preset.empty', $problem('pages', SourceMode::Fixed));
        self::assertSame('webcon_newsletter.sources:preset.unknownSource', $problem('news', SourceMode::Fixed, 1));
    }
}
