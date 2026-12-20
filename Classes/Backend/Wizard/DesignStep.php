<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend\Wizard;

use Webconsulting\WebconNewsletter\Backend\Labels;
use Webconsulting\WebconNewsletter\Contract\EmailRendererInterface;
use Webconsulting\WebconNewsletter\Domain\Enum\ColorScheme;
use Webconsulting\WebconNewsletter\Domain\Repository\IssueRepository;
use Webconsulting\WebconNewsletter\Email\EmailDocumentFactory;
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

        return [
            ...$variables,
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
