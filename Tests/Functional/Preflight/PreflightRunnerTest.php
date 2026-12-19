<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Preflight;

use PHPUnit\Framework\Attributes\Test;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightReport;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Dto\SourceSelection;
use Webconsulting\WebconNewsletter\Contract\CollectorInterface;
use Webconsulting\WebconNewsletter\Domain\Enum\CheckState;
use Webconsulting\WebconNewsletter\Domain\Enum\PreflightStage;
use Webconsulting\WebconNewsletter\Domain\Enum\SourceMode;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Repository\ItemRepository;
use Webconsulting\WebconNewsletter\Preflight\PreflightRunner;
use Webconsulting\WebconNewsletter\Tests\Functional\Handover\HandoverTestCase;

/** All checks together on a stored issue, with the real services behind them. */
final class PreflightRunnerTest extends HandoverTestCase
{
    protected array $siteSettings = ['newsletter' => [
        'company' => ['name' => 'Example e.U.', 'street' => 'Street 1', 'postcode' => '1010', 'city' => 'Vienna', 'email' => 'office@example.org', 'representatives' => 'Ada Example', 'mediaOwner' => 'Example e.U.', 'publisher' => 'Example e.U.', 'registerCourt' => 'Court', 'registerNumber' => 'FN 1a'],
        'legal' => ['imprintPid' => 3, 'privacyPid' => 4, 'tracking' => 'consent'],
    ]];

    #[Test]
    public function aCompleteIssuePassesInOrder(): void
    {
        $issue = $this->issueWithPage();
        $this->http()->answer(200)->answer(200)->answer(200);

        $report = $this->get(PreflightRunner::class)->run($issue);

        self::assertSame([], array_column($report->blocking(), 'check'));
        self::assertSame(['test-mail'], array_column($report->warnings(), 'check'));
        self::assertSame('fixture-check', $report->results[0]->check, 'registered by its interface, sorted by its position');
        self::assertCount(25, $report->results);
        self::assertSame(['HEAD /imprint', 'HEAD /page', 'HEAD /privacy'], $this->sortedCalls());
        // A good answer is kept, so approval and hand-over do not ask again.
        self::assertFalse($this->get(PreflightRunner::class)->run($issue)->isBlocked());
        self::assertCount(3, $this->http()->requests);
    }

    #[Test]
    public function whatChangedSinceIsFound(): void
    {
        $issue = $this->issueWithPage();
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['hidden' => 1], ['uid' => 21]);
        $this->http()->answer(404)->answer(404)->answer(200)->answer(200);

        $report = $this->get(PreflightRunner::class)->run($issue, PreflightStage::Handover);

        self::assertSame(['items-published', 'links', 'approved-content'], array_column($report->blocking(), 'check'));
        self::assertSame(['Page: Hidden or deleted'], self::resultOf($report, 'items-published')->details);
        self::assertSame(['https://newsletter.example/page (404)'], self::resultOf($report, 'links')->details);
    }

    #[Test]
    public function aCheckThatBreaksBlocks(): void
    {
        $issue = $this->createIssue(['title' => 'Break']);
        $this->http()->answer(200)->answer(200);

        $result = self::resultOf($this->get(PreflightRunner::class)->run($issue), 'fixture-check');

        self::assertSame(CheckState::Blocking, $result->state);
        self::assertSame('webcon_newsletter.preflight:broken', $result->message);
    }

    private function issueWithPage(): Issue
    {
        $this->getConnectionPool()->getConnectionForTable('pages')->insert('pages', ['uid' => 21, 'pid' => 1, 'doktype' => 1, 'title' => 'Page', 'slug' => '/page', 'abstract' => 'Text', 'crdate' => time()]);
        $issue = $this->createIssue(['intro' => '<p>Welcome</p>', 'send_at' => new \DateTimeImmutable('+1 day')]);
        $result = $this->get(CollectorInterface::class)->collect($issue, [new SourceSelection('pages', SourceMode::Fixed, [21])]);
        $this->get(ItemRepository::class)->saveCandidates($issue, $result->included, [], 1);

        return $this->read($issue);
    }

    /**
     * @return list<string>
     */
    private function sortedCalls(): array
    {
        $calls = $this->http()->calls();
        sort($calls);

        return $calls;
    }

    private static function resultOf(PreflightReport $report, string $check): PreflightResult
    {
        return array_find($report->results, static fn(PreflightResult $result): bool => $result->check === $check) ?? self::fail('No result of ' . $check);
    }
}
