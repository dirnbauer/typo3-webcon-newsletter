<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Ai;

use Netresearch\NrLlm\Exception\BudgetExceededException;
use Netresearch\NrLlm\Exception\InvalidArgumentException;
use Netresearch\NrLlm\Provider\Exception\ProviderException;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Webconsulting\WebconNewsletter\Contract\SummaryWriterInterface;
use Webconsulting\WebconNewsletter\Domain\Enum\AiState;
use Webconsulting\WebconNewsletter\Domain\Enum\LogAction;
use Webconsulting\WebconNewsletter\Domain\Enum\TextSource;
use Webconsulting\WebconNewsletter\Domain\Exception\NotEditableException;
use Webconsulting\WebconNewsletter\Domain\Exception\SummaryException;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Model\IssueItem;
use Webconsulting\WebconNewsletter\Domain\Repository\ItemRepository;
use Webconsulting\WebconNewsletter\Domain\Repository\LogRepository;

/** Drafts from EXT:nr_llm. A draft becomes the text of an item only through accept(). */
#[AsAlias(SummaryWriterInterface::class)]
readonly class SummaryWriter implements SummaryWriterInterface
{
    public function __construct(
        private Availability $availability,
        private SourceTextCollector $sourceText,
        private PromptFactory $prompts,
        private ItemRepository $items,
        private LogRepository $log,
        private LoggerInterface $logger,
    ) {}

    public function isAvailable(): bool
    {
        return $this->availability->isAvailable();
    }

    public function suggest(Issue $issue, IssueItem $item, int $user): IssueItem
    {
        $item = $this->current($issue, $item);
        if (!$issue->state->isEditable()) {
            throw NotEditableException::inState($issue->uid, $issue->state);
        }
        $completion = $this->availability->completion()
            ?? throw new SummaryException('No AI provider is available.', 1766180201, 'webcon_newsletter.ai:error.noProvider');
        $context = $this->sourceText->context($issue);
        $source = $this->sourceText->collect($item, $context)
            ?? throw new SummaryException('The record is not public.', 1766180202, 'webcon_newsletter.ai:error.notPublic');
        if ($source->body === '') {
            // A headline alone makes the model invent the rest.
            throw new SummaryException('The record has no text.', 1766180203, 'webcon_newsletter.ai:error.noSourceText');
        }

        try {
            $answer = $completion->completeStructured($this->prompts->prompt($source), PromptFactory::SCHEMA, $this->prompts->options($context, $user));
        } catch (\Throwable $exception) {
            throw $this->failure($exception, $item);
        }
        $summary = $answer->data['summary'] ?? null;
        $summary = is_string($summary) ? trim((string)preg_replace('/\s+/u', ' ', $summary)) : '';
        if ($summary === '') {
            throw new SummaryException('The answer has no summary.', 1766180204, 'webcon_newsletter.ai:error.unusable');
        }
        if (mb_strlen($summary) > PromptFactory::MAX_LENGTH) {
            throw new SummaryException('The summary is too long.', 1766180205, 'webcon_newsletter.ai:error.tooLong', ['length' => mb_strlen($summary), 'limit' => PromptFactory::MAX_LENGTH]);
        }

        $model = mb_substr($answer->response->model, 0, 255);
        $item = $this->items->update($issue, $item, [
            'ai_draft' => $summary,
            'ai_state' => AiState::Draft->value,
            'ai_model' => $model,
            'ai_generated_at' => time(),
        ], $user);
        $this->log->add($issue->uid, $issue->pid, LogAction::AiSuggested, $user, ['item' => $item->uid, 'model' => $model]);

        return $item;
    }

    public function accept(Issue $issue, IssueItem $item, int $user, ?string $editedText = null): IssueItem
    {
        $item = $this->withDraft($issue, $item);
        $text = trim($editedText ?? $item->aiDraft);
        if ($text === '') {
            throw new SummaryException('The text is empty.', 1766180206, 'webcon_newsletter.ai:error.emptyText');
        }
        $edited = $text !== $item->aiDraft;
        $item = $this->items->update($issue, $item, [
            'text' => $text,
            'text_source' => TextSource::Ai->value,
            'ai_state' => AiState::Accepted->value,
            'ai_accepted_by' => $user,
            'ai_accepted_at' => time(),
        ], $user);
        $this->log->add($issue->uid, $issue->pid, LogAction::AiAccepted, $user, ['item' => $item->uid, 'model' => $item->aiModel, 'edited' => $edited]);

        return $item;
    }

    public function discard(Issue $issue, IssueItem $item, int $user): IssueItem
    {
        $item = $this->withDraft($issue, $item);

        return $this->items->update($issue, $item, ['ai_draft' => '', 'ai_state' => AiState::Discarded->value], $user);
    }

    /** The item as it is stored: the caller's copy may be older than another editor's change. */
    private function current(Issue $issue, IssueItem $item): IssueItem
    {
        $current = $this->items->find($item->uid);

        return $current !== null && $current->issue === $issue->uid
            ? $current
            : throw new SummaryException('The item is gone.', 1766180207, 'webcon_newsletter.ai:error.gone');
    }

    private function withDraft(Issue $issue, IssueItem $item): IssueItem
    {
        $current = $this->current($issue, $item);
        // What the editor saw is what gets accepted.
        return $current->hasOpenDraft() && $current->aiDraft === $item->aiDraft
            ? $current
            : throw new SummaryException('The draft is not open any more.', 1766180208, 'webcon_newsletter.ai:error.noDraft');
    }

    /** In plain words for the editor. The provider's own message may quote the prompt or the account. */
    private function failure(\Throwable $exception, IssueItem $item): SummaryException
    {
        $this->logger->warning('No AI summary for item {item}: {exception} ({code})', ['item' => $item->uid, 'exception' => $exception::class, 'code' => $exception->getCode()]);
        for ($cause = $exception; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof BudgetExceededException) {
                return new SummaryException('The AI budget is used up.', 1766180209, 'webcon_newsletter.ai:error.budget', [], $exception);
            }
        }

        return match (true) {
            $exception instanceof InvalidArgumentException => new SummaryException('The answer does not fit the schema.', 1766180210, 'webcon_newsletter.ai:error.unusable', [], $exception),
            $exception instanceof ProviderException => new SummaryException('The AI provider did not answer.', 1766180211, 'webcon_newsletter.ai:error.provider', [], $exception),
            default => new SummaryException('The AI request failed.', 1766180212, 'webcon_newsletter.ai:error.failed', [], $exception),
        };
    }
}
