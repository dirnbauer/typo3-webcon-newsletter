<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend\Wizard;

use Webconsulting\WebconNewsletter\Ai\ImageDrafts;
use Webconsulting\WebconNewsletter\Backend\Labels;
use Webconsulting\WebconNewsletter\Contract\EmailRendererInterface;
use Webconsulting\WebconNewsletter\Domain\Enum\ColorScheme;
use Webconsulting\WebconNewsletter\Domain\Exception\NewsletterException;
use Webconsulting\WebconNewsletter\Domain\Repository\IssueRepository;
use Webconsulting\WebconNewsletter\Domain\Repository\ItemRepository;
use Webconsulting\WebconNewsletter\Email\EmailDocumentFactory;
use Webconsulting\WebconNewsletter\Email\ImageResolver;
use Webconsulting\WebconNewsletter\Email\TokenRepository;
use Webconsulting\WebconNewsletter\Support\Cast;

/** Step 5: the theme preset and the preview of the mail. */
readonly class DesignStep implements StepInterface
{
    private const string L = 'webcon_newsletter.wizard:step5.';
    public const int AMBER_BYTES = 80000;
    public const int MAX_BYTES = 100000;

    public function __construct(
        private IssueRepository $issues,
        private EmailDocumentFactory $documentFactory,
        private EmailRendererInterface $renderer,
        private TokenRepository $tokens,
        private Labels $labels,
        private ItemRepository $items,
        private ImageDrafts $pictures,
        private ImageResolver $images,
    ) {}

    public function number(): int
    {
        return 5;
    }

    public function isComplete(WizardContext $context): bool
    {
        return $context->issue !== null;
    }

    public function view(WizardContext $context, array $input): array
    {
        $issue = $context->issue();
        $query = $context->request->getQueryParams();
        $preset = $issue->preset !== '' && $this->tokens->has($issue->preset) ? $issue->preset : $context->masterData->design->preset;
        $selected = Cast::string($query['preset'] ?? '');
        if ($this->tokens->has($selected)) {
            $preset = $selected;
        }
        $tab = in_array($query['tab'] ?? '', ['text', 'source'], true) ? Cast::string($query['tab']) : 'html';
        $variables = [
            'presets' => array_map(fn(string $id): array => [
                'id' => $id,
                'label' => $this->labels->get(self::L . 'preset.' . $id) ?: $id,
                'selected' => $id === $preset,
                'isDefault' => $id === $context->masterData->design->preset,
                'colors' => array_map(
                    fn(int $index, string $token): array => ['x' => 1 + $index * 14, 'color' => $this->tokens->forPreset($id)['light'][$token]],
                    [0, 1, 2],
                    ['background', 'primary', 'muted'],
                ),
            ], $this->tokens->presets()),
            'preset' => $preset,
            'tab' => $tab,
            'width' => ($query['width'] ?? '') === '360' ? 360 : 600,
            'scheme' => ($query['scheme'] ?? '') === 'dark' ? 'dark' : 'light',
            'lightOnly' => $context->masterData->design->colorScheme === ColorScheme::LightOnly,
            'hasLogo' => $context->masterData->design->logo !== '',
            'failure' => '',
        ];
        try {
            $email = $this->renderer->render($this->documentFactory->forIssue($issue, $preset));
        } catch (\Throwable $exception) {
            return [...$variables, 'failure' => $exception->getMessage()];
        }
        $bytes = $email->bytes();
        $rows = $tab === 'html' ? $this->pictureRows($context) : [];

        return [
            ...$variables,
            'pictureRows' => $rows,
            'showPictures' => count($rows) === 1 || array_any($rows, static fn(array $row): bool => isset($row['pictureDraft']) || isset($row['altDraft'])),
            'text' => $email->text,
            'source' => $email->html,
            'bytes' => $bytes,
            'size' => $this->labels->get(self::L . 'size.value', ['size' => round($bytes / 1000, 1), 'max' => self::MAX_BYTES / 1000]),
            'sizeState' => $bytes >= self::MAX_BYTES ? 'blocking' : ($bytes >= self::AMBER_BYTES ? 'warning' : 'passed'),
            'sizeBadge' => $bytes >= self::MAX_BYTES ? 'danger' : ($bytes >= self::AMBER_BYTES ? 'warning' : 'success'),
            'percent' => min(100, (int)round($bytes / self::MAX_BYTES * 100)),
            'maxBytes' => self::MAX_BYTES,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function pictureRows(WizardContext $context): array
    {
        $issue = $context->issue();
        $rows = [];
        foreach ($this->items->findByIssue($issue->uid, false) as $item) {
            $row = ['uid' => $item->uid, 'title' => $item->title];
            if (!$item->picture()) {
                $rows[] = $row + ['missing' => true, 'canGenerate' => $this->pictures->available($issue), 'pictureDraft' => $this->pictures->preview($item)];
            } elseif (!$item->showImage) {
                $rows[] = $row + ['hidden' => true];
            } elseif ($item->aiImageAlt === '') {
                $file = $this->images->undescribed($item->picture());
                if ($file !== null) {
                    $rows[] = $row + [
                        'imageUrl' => $file['url'],
                        'altDraft' => $this->pictures->altPreview($item, $file['bytes']),
                        'canDescribe' => $this->pictures->canDescribe(),
                    ];
                }
            }
        }

        return $rows;
    }

    public function handle(WizardContext $context, string $action, string $argument, array $input): StepResult
    {
        $issue = $context->issue();
        $result = new StepResult($issue);
        $preset = Cast::string($input['preset'] ?? '');
        if (!$this->tokens->has($preset)) {
            $result->error('preset', $this->labels->get(self::L . 'error.preset'));

            return $result;
        }
        $result->issue = $issue = $this->issues->update($issue, ['preset' => $preset], $context->user);
        if (in_array($action, ['picture', 'usePicture', 'discardPicture', 'showImage', 'describe', 'useAlt', 'discardAlt'], true)) {
            $item = $this->items->find((int)$argument);
            $result->stay = true;
            $result->focus = 'preview';
            if (!$item || $item->issue !== $issue->uid || $item->excluded) {
                $result->notice(StepResult::ERROR, $this->labels->get('webcon_newsletter.ai:error.gone'));

                return $result;
            }
            $fields = Cast::map(Cast::map($input['items'] ?? [])[$item->uid] ?? []);
            $token = Cast::string($fields['picture_token'] ?? '');
            $alt = Cast::string($fields['picture_alt'] ?? '');
            try {
                match ($action) {
                    'picture' => $this->pictures->prepare($issue, $item),
                    'usePicture', 'discardPicture' => $this->pictures->review($issue, $item, $token, $action === 'usePicture' ? $alt : null),
                    'showImage' => $item->picture() ? $this->items->update($issue, $item, ['show_image' => true], $context->user) : null,
                    'describe' => $this->pictures->describe($issue, $item, null, null),
                    'useAlt', 'discardAlt' => $this->pictures->describe($issue, $item, $token, $action === 'useAlt' ? $alt : null),
                };
                if ($action === 'picture' || $action === 'describe') {
                    $result->focus = 'item-' . $item->uid . '-picture';
                }
            } catch (NewsletterException $error) {
                $result->notice(StepResult::ERROR, $this->labels->get($error->label(), $error->arguments()));
            }
            $result->issue = $this->issues->find($issue->uid);

            return $result;
        }
        if ($action === 'apply') {
            $result->stay = true;
            $result->focus = 'preview';

            return $result;
        }
        try {
            $bytes = $this->renderer->render($this->documentFactory->forIssue($issue))->bytes();
            if ($bytes >= self::MAX_BYTES) {
                $result->error('size', $this->labels->get(self::L . 'error.size', ['size' => round($bytes / 1000, 1), 'max' => self::MAX_BYTES / 1000]));
            }
        } catch (\Throwable) {
            $result->error('preview', $this->labels->get(self::L . 'failure.title'));
        }

        return $result;
    }
}
