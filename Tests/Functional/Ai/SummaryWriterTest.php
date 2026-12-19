<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Ai;

use Netresearch\NrLlm\Domain\Model\CompletionResponse;
use Netresearch\NrLlm\Domain\Model\StructuredCompletionResponse;
use Netresearch\NrLlm\Domain\Model\UsageStatistics;
use Netresearch\NrLlm\Exception\BudgetExceededException;
use Netresearch\NrLlm\Exception\InvalidArgumentException;
use Netresearch\NrLlm\Provider\Exception\ProviderConnectionException;
use Netresearch\NrLlm\Service\Feature\CompletionServiceInterface;
use Netresearch\NrLlm\Service\LlmServiceManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Webconsulting\WebconNewsletter\Ai\Availability;
use Webconsulting\WebconNewsletter\Ai\PromptFactory;
use Webconsulting\WebconNewsletter\Ai\SourceTextCollector;
use Webconsulting\WebconNewsletter\Ai\SummaryWriter;
use Webconsulting\WebconNewsletter\Contract\SummaryWriterInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\SourceSelection;
use Webconsulting\WebconNewsletter\Domain\Enum\AiState;
use Webconsulting\WebconNewsletter\Domain\Enum\LogAction;
use Webconsulting\WebconNewsletter\Domain\Enum\SourceMode;
use Webconsulting\WebconNewsletter\Domain\Enum\TextSource;
use Webconsulting\WebconNewsletter\Domain\Exception\NotEditableException;
use Webconsulting\WebconNewsletter\Domain\Exception\SummaryException;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Model\IssueItem;
use Webconsulting\WebconNewsletter\Domain\Model\LogEntry;
use Webconsulting\WebconNewsletter\Domain\Repository\IssueRepository;
use Webconsulting\WebconNewsletter\Domain\Repository\ItemRepository;
use Webconsulting\WebconNewsletter\Domain\Repository\LogRepository;
use Webconsulting\WebconNewsletter\Tests\Functional\Source\SourceTestCase;
use Webconsulting\WebconNewsletter\Tests\Support\CollectingLogger;

/** Drafts with a completion service that answers from the test. EXT:nr_llm itself is not installed. */
final class SummaryWriterTest extends SourceTestCase
{
    private Issue $issue;
    private IssueItem $item;
    private CollectingLogger $logger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logger = new CollectingLogger();
        $this->page(20, ['title' => 'Our year', 'abstract' => 'What we did', 'crdate' => time()]);
        $this->issue = $this->createIssue();
        $result = $this->collect($this->issue, new SourceSelection('pages', SourceMode::Fixed, [20]));
        $this->item = $this->get(ItemRepository::class)->saveCandidates($this->issue, $result->included, [], 1)[0];
    }

    #[Test]
    public function theContainerOffersNothingWithoutTheExtension(): void
    {
        $writer = $this->get(SummaryWriterInterface::class);

        self::assertFalse($writer->isAvailable());
        $this->expectExceptionObject(new SummaryException('No AI provider is available.', 1766180201, 'webcon_newsletter.ai:error.noProvider'));
        $writer->suggest($this->issue, $this->item, 1);
    }

    #[Test]
    public function aSuggestionIsADraftOnly(): void
    {
        $item = $this->writer("  We did <b>much</b>.\n\nRead more. ")->suggest($this->issue, $this->item, 2);

        self::assertSame('We did <b>much</b>. Read more.', $item->aiDraft, 'stored as text, escaped where it is shown');
        self::assertTrue($item->hasOpenDraft());
        self::assertSame('test-model', $item->aiModel);
        self::assertNotNull($item->aiGeneratedAt);
        self::assertSame('What we did', $item->text);
        self::assertSame(TextSource::Abstract, $item->textSource);
        self::assertSame(LogAction::AiSuggested, $this->lastAction());
    }

    #[Test]
    public function acceptingMakesItTheText(): void
    {
        $writer = $this->writer('A draft.');
        $item = $writer->accept($this->issue, $writer->suggest($this->issue, $this->item, 2), 2);

        self::assertSame(['A draft.', TextSource::Ai, AiState::Accepted, 2], [$item->text, $item->textSource, $item->aiState, $item->aiAcceptedBy]);
        self::assertNotNull($item->aiAcceptedAt);
        self::assertSame(LogAction::AiAccepted, $this->lastAction());

        $this->expectExceptionObject(new SummaryException('The draft is not open any more.', 1766180208, 'webcon_newsletter.ai:error.noDraft'));
        $writer->accept($this->issue, $item, 2);
    }

    #[Test]
    public function anEditedDraftCanBeAccepted(): void
    {
        $writer = $this->writer('A draft.');
        $item = $writer->suggest($this->issue, $this->item, 1);
        self::assertSame('Better.', $writer->accept($this->issue, $item, 1, ' Better. ')->text);

        $item = $writer->suggest($this->issue, $item, 1);
        $this->expectExceptionObject(new SummaryException('The text is empty.', 1766180206, 'webcon_newsletter.ai:error.emptyText'));
        $writer->accept($this->issue, $item, 1, ' ');
    }

    #[Test]
    public function aNewerDraftIsNotAcceptedUnseen(): void
    {
        $seen = $this->writer('First.')->suggest($this->issue, $this->item, 1);
        $this->writer('Second.')->suggest($this->issue, $this->item, 1);

        $this->expectExceptionObject(new SummaryException('The draft is not open any more.', 1766180208, 'webcon_newsletter.ai:error.noDraft'));
        $this->writer('')->accept($this->issue, $seen, 1);
    }

    #[Test]
    public function discardingLeavesTheText(): void
    {
        $writer = $this->writer('A draft.');
        $item = $writer->discard($this->issue, $writer->suggest($this->issue, $this->item, 1), 1);

        self::assertSame(['What we did', TextSource::Abstract, AiState::Discarded, ''], [$item->text, $item->textSource, $item->aiState, $item->aiDraft]);
    }

    /**
     * @return iterable<string, array{string|\Closure(): \Throwable, string}>
     */
    public static function failures(): iterable
    {
        yield 'too long' => [str_repeat('ä', 321), 'error.tooLong'];
        yield 'empty' => [' ', 'error.unusable'];
        yield 'schema not met' => [static fn(): \Throwable => new InvalidArgumentException('secret prompt', 1784500001), 'error.unusable'];
        yield 'provider' => [static fn(): \Throwable => new ProviderConnectionException('secret prompt', 1), 'error.provider'];
        yield 'anything else' => [static fn(): \Throwable => new \TypeError('secret prompt', 1), 'error.failed'];
        $budget = static fn(): \Throwable => (new \ReflectionClass(BudgetExceededException::class))->newInstanceWithoutConstructor();
        yield 'budget' => [$budget, 'error.budget'];
        yield 'budget inside another error' => [static fn(): \Throwable => new ProviderConnectionException('secret prompt', 1, $budget()), 'error.budget'];
    }

    /**
     * @param string|\Closure(): \Throwable $answer
     */
    #[Test]
    #[DataProvider('failures')]
    public function aFailureKeepsTheItemAsItWas(string|\Closure $answer, string $label): void
    {
        try {
            $this->writer(is_string($answer) ? $answer : $answer())->suggest($this->issue, $this->item, 1);
            self::fail('No exception');
        } catch (SummaryException $exception) {
            self::assertSame('webcon_newsletter.ai:' . $label, $exception->label());
            self::assertStringNotContainsString('secret', $exception->getMessage() . $this->logger->lines());
        }
        self::assertEquals($this->item, $this->get(ItemRepository::class)->find($this->item->uid));
    }

    #[Test]
    public function exactlyTheLimitIsAllowed(): void
    {
        self::assertSame(320, mb_strlen($this->writer(str_repeat('ä', 320))->suggest($this->issue, $this->item, 1)->aiDraft));
    }

    #[Test]
    public function aClosedIssueCostsNoRequest(): void
    {
        $this->getConnectionPool()->getConnectionForTable(IssueRepository::TABLE)->update(IssueRepository::TABLE, ['state' => 'scheduled'], ['uid' => $this->issue->uid]);
        $issue = $this->get(IssueRepository::class)->find($this->issue->uid);
        self::assertNotNull($issue);

        $this->expectException(NotEditableException::class);
        $this->writer(null)->suggest($issue, $this->item, 1);
    }

    #[Test]
    public function whatIsNotPublicIsNotSent(): void
    {
        // Public when the mail goes out, but not yet.
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['starttime' => time() + 60], ['uid' => 20]);

        $this->expectExceptionObject(new SummaryException('The record is not public.', 1766180202, 'webcon_newsletter.ai:error.notPublic'));
        $this->writer(null)->suggest($this->issue, $this->item, 1);
    }

    #[Test]
    public function aRecordWithoutTextIsNotInvented(): void
    {
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['abstract' => ''], ['uid' => 20]);

        $this->expectExceptionObject(new SummaryException('The record has no text.', 1766180203, 'webcon_newsletter.ai:error.noSourceText'));
        $this->writer(null)->suggest($this->issue, $this->item, 1);
    }

    /**
     * @param string|\Throwable|null $answer null: no request is expected
     */
    private function writer(string|\Throwable|null $answer): SummaryWriter
    {
        $manager = self::createStub(LlmServiceManagerInterface::class);
        $manager->method('hasAvailableProvider')->willReturn(true);
        if ($answer === null) {
            $completion = $this->createMock(CompletionServiceInterface::class);
            $completion->expects(self::never())->method('completeStructured');
        } else {
            $completion = self::createStub(CompletionServiceInterface::class);
        }
        if ($answer instanceof \Throwable) {
            $completion->method('completeStructured')->willThrowException($answer);
        } elseif ($answer !== null) {
            $usage = new UsageStatistics(1, 1, 2);
            $completion->method('completeStructured')->willReturn(new StructuredCompletionResponse(['summary' => $answer], new CompletionResponse('{}', 'test-model', $usage), $usage, 1));
        }

        return new SummaryWriter(
            new Availability($manager, $completion),
            $this->get(SourceTextCollector::class),
            new PromptFactory(),
            $this->get(ItemRepository::class),
            $this->get(LogRepository::class),
            $this->logger,
        );
    }

    private function lastAction(): ?LogAction
    {
        $actions = array_map(static fn(LogEntry $entry): LogAction => $entry->action, $this->get(LogRepository::class)->findByIssue($this->issue->uid));

        return array_find([LogAction::AiAccepted, LogAction::AiSuggested], static fn(LogAction $action): bool => in_array($action, $actions, true));
    }
}
