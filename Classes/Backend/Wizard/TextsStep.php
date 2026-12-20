<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend\Wizard;

use TYPO3\CMS\Core\Resource\ResourceFactory;
use Webconsulting\WebconNewsletter\Ai\ImageDrafts;
use Webconsulting\WebconNewsletter\Backend\Labels;
use Webconsulting\WebconNewsletter\Contract\CollectorInterface;
use Webconsulting\WebconNewsletter\Contract\SummaryWriterInterface;
use Webconsulting\WebconNewsletter\Domain\Enum\AiState;
use Webconsulting\WebconNewsletter\Domain\Enum\TextSource;
use Webconsulting\WebconNewsletter\Domain\Exception\NewsletterException;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Model\IssueItem;
use Webconsulting\WebconNewsletter\Domain\Repository\IssueRepository;
use Webconsulting\WebconNewsletter\Domain\Repository\ItemRepository;
use Webconsulting\WebconNewsletter\Support\Cast;

/** Step 3: title, text, image and order of every item, and the AI's drafts. */
readonly class TextsStep implements StepInterface
{
    private const string L = 'webcon_newsletter.wizard:step3.';
    public const int MAX_TITLE = 120;
    public const int MAX_TEXT = 400;

    public function __construct(
        private IssueRepository $issues,
        private ItemRepository $items,
        private CollectorInterface $collector,
        private SummaryWriterInterface $summaries,
        private ImageDrafts $pictures,
        private ResourceFactory $resourceFactory,
        private Labels $labels,
    ) {}

    public function number(): int
    {
        return 3;
    }

    public function isComplete(WizardContext $context): bool
    {
        if ($context->issue === null) {
            return false;
        }
        $items = $this->items->findByIssue($context->issue->uid, false);
        foreach ($items as $item) {
            if (trim($item->text) === '' || trim($item->title) === '' || $item->hasOpenDraft()) {
                return false;
            }
        }

        return $items !== [];
    }

    public function view(WizardContext $context, array $input): array
    {
        $issue = $context->issue();
        $posted = Cast::map($input['items'] ?? []);
        $items = $this->items->findByIssue($issue->uid, false);
        $rows = [];
        $withoutText = 0;
        $canGenerate = $this->pictures->available($issue);
        foreach ($items as $index => $item) {
            $own = Cast::map($posted[(string)$item->uid] ?? []);
            $text = array_key_exists('text', $own) ? Cast::string($own['text']) : $item->text;
            $gone = $this->isGone($issue, $item);
            $withoutText += trim($text) === '' && !$item->hasOpenDraft() && !$gone ? 1 : 0;
            $rows[] = [
                'uid' => $item->uid,
                'number' => $index + 1,
                'title' => array_key_exists('title', $own) ? Cast::string($own['title']) : $item->title,
                'text' => $text,
                'source' => $this->labels->get($item->textSource->label()),
                'hasSource' => $item->textSource !== TextSource::None,
                'url' => $item->url,
                'image' => $this->image($item),
                'generated' => $item->aiImageFileUid > 0,
                'canGenerate' => !$gone && $item->picture() === 0 && $canGenerate,
                'pictureDraft' => !$gone && !$item->picture() ? $this->pictures->preview($item) : null,
                'showImage' => $own === [] ? $item->showImage : Cast::bool($own['show_image'] ?? false),
                'draft' => $item->hasOpenDraft() ? $item->aiDraft : '',
                'draftEdit' => Cast::string(Cast::map($input['draft_edit'] ?? [])[(string)$item->uid] ?? $item->aiDraft),
                'gone' => $gone,
                'first' => $index === 0,
                'last' => $index === count($items) - 1,
            ];
        }

        return [
            'items' => $rows,
            'count' => count($rows),
            'maxTitle' => self::MAX_TITLE,
            'maxText' => self::MAX_TEXT,
            'ai' => $this->aiAvailable(),
            'withoutText' => $withoutText,
            'suggestAllText' => $this->labels->get(self::L . 'ai.suggestAll', ['count' => $withoutText]),
        ];
    }

    public function handle(WizardContext $context, string $action, string $argument, array $input): StepResult
    {
        $issue = $context->issue();
        $result = new StepResult($issue);
        $posted = Cast::map($input['items'] ?? []);
        $uid = (int)$argument;

        // What the editor typed is kept whatever button was pressed.
        foreach ($this->items->findByIssue($issue->uid, false) as $index => $item) {
            $own = Cast::map($posted[(string)$item->uid] ?? []);
            if ($own === [] || ($action === 'remove' && $item->uid === $uid)) {
                continue;
            }
            $fields = [];
            $title = trim(Cast::string($own['title'] ?? $item->title));
            $text = trim((string)preg_replace('/\R/u', "\n", Cast::string($own['text'] ?? $item->text)));
            if ($title === '') {
                $result->error('item-' . $item->uid . '-title', $this->labels->get(self::L . 'error.title', ['number' => $index + 1]));
            } elseif (mb_strlen($title) > self::MAX_TITLE) {
                $result->error('item-' . $item->uid . '-title', $this->labels->get(self::L . 'error.titleLong', ['number' => $index + 1, 'max' => self::MAX_TITLE]));
            } else {
                $fields['title'] = $title;
            }
            if (mb_strlen($text) > self::MAX_TEXT) {
                $result->error('item-' . $item->uid . '-text', $this->labels->get(self::L . 'error.textLong', ['number' => $index + 1, 'max' => self::MAX_TEXT, 'length' => mb_strlen($text)]));
            } else {
                $fields['text'] = $text;
                if ($text !== $item->text) {
                    $fields['text_source'] = $text === '' ? TextSource::None->value : TextSource::Manual->value;
                }
                if ($text === '' && !$item->hasOpenDraft()) {
                    $result->error('item-' . $item->uid . '-text', $this->labels->get(self::L . 'error.text', ['number' => $index + 1, 'title' => $item->title]));
                }
            }
            if ($item->picture() > 0) {
                $fields['show_image'] = Cast::bool($own['show_image'] ?? false);
            }
            $this->items->update($issue, $item, $fields, $context->user);
        }

        $item = $uid > 0 ? $this->items->find($uid) : null;
        if ($item !== null && $item->issue !== $issue->uid) {
            $item = null;
        }
        try {
            match (true) {
                $item === null => null,
                $action === 'up', $action === 'down' => $this->items->move($issue, $item, $action === 'up', $context->user),
                $action === 'remove' => $this->items->remove($issue, $item, $context->user),
                $action === 'picture' => $this->pictures->prepare($issue, $item),
                $action === 'usePicture', $action === 'discardPicture' => $this->pictures->review(
                    $issue, $item, Cast::string($posted[$uid]['picture_token'] ?? ''),
                    $action === 'usePicture' ? Cast::string($posted[$uid]['picture_alt'] ?? '') : null,
                ),
                $action === 'removePicture' && $item->aiImageFileUid > 0 => $this->items->update($issue, $item, [
                    'ai_image_file' => 0, 'ai_image_alt' => '', 'show_image' => false,
                ], $context->user),
                $action === 'suggest' => $this->summaries->suggest($issue, $item, $context->user),
                $action === 'accept' => $this->summaries->accept($issue, $item, $context->user),
                $action === 'editaccept' => $this->summaries->accept($issue, $item, $context->user, trim(Cast::string(Cast::map($input['draft_edit'] ?? [])[(string)$uid] ?? ''))),
                $action === 'discard' => $this->summaries->discard($issue, $item, $context->user),
                default => null,
            };
            if ($action === 'suggestAll') {
                foreach ($this->items->findByIssue($issue->uid, false) as $candidate) {
                    if (trim($candidate->text) === '' && !$candidate->hasOpenDraft()) {
                        $this->summaries->suggest($issue, $candidate, $context->user);
                    }
                }
            }
        } catch (NewsletterException $exception) {
            $result->notice(StepResult::ERROR, $this->labels->get($exception->label(), $exception->arguments()) ?: $exception->getMessage());
        }

        if ($action !== 'save') {
            // An item's own button: the page comes back to that item and does not judge the others yet.
            $result->errors = [];
            $result->stay = true;
            $result->focus = match ($action) {
                'remove' => 'items',
                'picture', 'usePicture', 'discardPicture', 'removePicture' => 'item-' . $uid . '-picture',
                'up', 'down' => 'item-' . $uid . '-' . $action,
                'suggest', 'suggestAll' => $uid > 0 ? 'item-' . $uid . '-draft' : 'items',
                default => 'item-' . $uid . '-text',
            };
            if ($action === 'remove' && $item !== null) {
                $result->notice(StepResult::OK, $this->labels->get(self::L . 'removed', ['title' => $item->title]));
            }
        }

        $remaining = $this->items->findByIssue($issue->uid, false);
        foreach ($action === 'save' ? $remaining : [] as $index => $current) {
            if ($current->aiState === AiState::Draft) {
                $result->error('item-' . $current->uid . '-draft', $this->labels->get(self::L . 'error.openDraft', ['number' => $index + 1, 'title' => $current->title]));
            }
            if ($this->isGone($issue, $current)) {
                $result->error('item-' . $current->uid . '-remove', $this->labels->get(self::L . 'error.gone', ['number' => $index + 1, 'title' => $current->title]));
            }
        }
        if ($action === 'save' && $remaining === []) {
            $result->error('items', $this->labels->get(self::L . 'error.empty'));
        }
        $result->issue = $this->issues->find($issue->uid) ?? $issue;

        return $result;
    }

    public function aiAvailable(): bool
    {
        try {
            return $this->summaries->isAvailable();
        } catch (\Throwable) {
            return false;
        }
    }

    /** The record was hidden or deleted since it was collected, or lost its translation. */
    private function isGone(Issue $issue, IssueItem $item): bool
    {
        try {
            $candidate = $this->collector->recheck($issue, $item);
        } catch (\Throwable) {
            return false;
        }

        return $candidate === null || !$candidate->isIncluded();
    }

    /**
     * @return array{file: object, alt: string}|null
     */
    private function image(IssueItem $item): ?array
    {
        if ($item->picture() <= 0) {
            return null;
        }
        try {
            $file = $this->resourceFactory->getFileObject($item->picture());
        } catch (\Throwable) {
            return null;
        }

        return ['file' => $file, 'alt' => $item->aiImageFileUid ? ($item->aiImageAlt ?: $item->title) : trim(Cast::string($file->getProperty('alternative')))];
    }
}
