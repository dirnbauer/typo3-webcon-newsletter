<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Domain;

use PHPUnit\Framework\Attributes\Test;
use Webconsulting\WebconNewsletter\Domain\Dto\Candidate;
use Webconsulting\WebconNewsletter\Domain\Dto\SourceSelection;
use Webconsulting\WebconNewsletter\Domain\Enum\IssueState;
use Webconsulting\WebconNewsletter\Domain\Enum\LogAction;
use Webconsulting\WebconNewsletter\Domain\Enum\SourceMode;
use Webconsulting\WebconNewsletter\Domain\Enum\TextSource;
use Webconsulting\WebconNewsletter\Domain\Exception\ConcurrentChangeException;
use Webconsulting\WebconNewsletter\Domain\Exception\InvalidTransitionException;
use Webconsulting\WebconNewsletter\Domain\Exception\NotEditableException;
use Webconsulting\WebconNewsletter\Domain\IssueStateMachine;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Model\IssueItem;
use Webconsulting\WebconNewsletter\Domain\Model\LogEntry;
use Webconsulting\WebconNewsletter\Domain\Repository\IssueRepository;
use Webconsulting\WebconNewsletter\Domain\Repository\ItemRepository;
use Webconsulting\WebconNewsletter\Domain\Repository\LogRepository;
use Webconsulting\WebconNewsletter\Tests\Functional\NewsletterTestCase;

final class IssueRepositoryTest extends NewsletterTestCase
{
    #[Test]
    public function anIssueIsReadAsItWasWritten(): void
    {
        $selection = new SourceSelection('pages', SourceMode::Container, [3], 2, 30, options: ['x' => 'y']);
        $issue = $this->createIssue(['sources' => [$selection]]);

        $issue = $this->get(IssueRepository::class)->find($issue->uid);

        self::assertNotNull($issue);
        self::assertSame(IssueState::Draft, $issue->state);
        self::assertSame('2027-01-15', $issue->issueDate->format('Y-m-d'));
        self::assertSame((new \DateTimeImmutable('2027-01-15 09:00:00'))->getTimestamp(), $issue->sendAt?->getTimestamp());
        self::assertSame([1], $issue->listIds);
        self::assertEquals([$selection], $issue->sources);
        self::assertSame(1, $issue->createdBy);
        self::assertSame([LogAction::Created], $this->actions($issue));
        self::assertTrue($this->get(IssueRepository::class)->isTitleTaken('test', 'Newsletter January 2027'));
        self::assertFalse($this->get(IssueRepository::class)->isTitleTaken('test', 'Newsletter January 2027', $issue->uid));
    }

    #[Test]
    public function aChangeWithdrawsTheApprovalAndLogsIt(): void
    {
        $issue = $this->approved();

        $issue = $this->get(IssueRepository::class)->update($issue, ['subject' => 'Another subject'], 2);

        self::assertSame(IssueState::Draft, $issue->state);
        self::assertSame('Another subject', $issue->subject);
        self::assertNull($issue->approvedAt);
        self::assertSame('', $issue->contentHash);
        self::assertSame(2, $issue->editedBy);
        self::assertSame(LogAction::ApprovalWithdrawn, $this->actions($issue)[0]);
    }

    #[Test]
    public function savingWithoutAChangeKeepsTheApproval(): void
    {
        $issue = $this->approved();

        $issue = $this->get(IssueRepository::class)->update($issue, ['subject' => 'News in January', 'list_ids' => [1], 'issue_date' => new \DateTimeImmutable('2027-01-15')], 2);

        self::assertSame(IssueState::Approved, $issue->state);
    }

    #[Test]
    public function aNewSendDateKeepsTheApproval(): void
    {
        $issue = $this->approved();

        $issue = $this->get(IssueRepository::class)->update($issue, ['send_at' => new \DateTimeImmutable('2027-01-16 10:00')], 2);

        self::assertSame(IssueState::Approved, $issue->state);
        self::assertSame('2027-01-16 10:00', $issue->sendAt?->format('Y-m-d H:i'));
    }

    #[Test]
    public function aScheduledIssueIsClosed(): void
    {
        $machine = $this->get(IssueStateMachine::class);
        $issue = $this->approved();
        foreach ([IssueState::HandingOver, IssueState::HandedOver, IssueState::Scheduled] as $state) {
            $issue = $machine->transition($issue, $state, 1);
        }

        $this->expectException(NotEditableException::class);
        $this->get(IssueRepository::class)->update($issue, ['subject' => 'Too late'], 1);
    }

    #[Test]
    public function aWayThatIsNotInTheTableIsRefused(): void
    {
        $this->expectException(InvalidTransitionException::class);
        $this->get(IssueStateMachine::class)->transition($this->createIssue(), IssueState::Sent, 1);
    }

    #[Test]
    public function twoHandOversAtOnceAreOne(): void
    {
        $machine = $this->get(IssueStateMachine::class);
        $issue = $this->approved();
        $machine->transition($issue, IssueState::HandingOver, 1);

        try {
            $machine->transition($issue, IssueState::HandingOver, 2);
            self::fail('The second one has to fail.');
        } catch (ConcurrentChangeException) {
            self::assertCount(3, $this->actions($issue), 'a refused change is not logged');
        }
    }

    #[Test]
    public function collectingAgainKeepsTheEditorsText(): void
    {
        $items = $this->get(ItemRepository::class);
        $issue = $this->createIssue();
        $first = new Candidate('pages', 'pages', 3, 'Imprint', 'Text', TextSource::Abstract, 'https://newsletter.example/imprint', origin: 'fixed');
        $second = new Candidate('pages', 'pages', 4, 'Privacy', origin: 'fixed');
        [$imprint] = $items->saveCandidates($issue, [$first, $second], ['pages:4'], 1);
        $items->update($issue, $imprint, ['text' => 'My own text', 'text_source' => 'manual'], 1);

        $third = new Candidate('pages', 'pages', 1, 'Home', origin: 'node:1');
        $result = $items->saveCandidates($issue, [$third, $first], [], 1);

        self::assertSame(['pages:3', 'pages:1'], array_map(static fn(IssueItem $item): string => $item->key(), $result));
        self::assertSame('My own text', $result[0]->text);
        self::assertSame(TextSource::Manual, $result[0]->textSource);
        self::assertSame(TextSource::None, $result[1]->textSource);

        $moved = $items->move($issue, $result[1], true, 1);
        self::assertSame(['pages:1', 'pages:3'], array_map(static fn(IssueItem $item): string => $item->key(), $moved));
    }

    private function approved(): Issue
    {
        return $this->get(IssueStateMachine::class)->transition(
            $this->createIssue(),
            IssueState::Approved,
            1,
            ['approved_by' => 1, 'approved_at' => time(), 'content_hash' => str_repeat('a', 64)],
            LogAction::Approved,
        );
    }

    /**
     * @return list<LogAction>
     */
    private function actions(Issue $issue): array
    {
        return array_map(static fn(LogEntry $entry): LogAction => $entry->action, $this->get(LogRepository::class)->findByIssue($issue->uid));
    }
}
