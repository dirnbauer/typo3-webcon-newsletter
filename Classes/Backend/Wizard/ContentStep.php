<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend\Wizard;

use TYPO3\CMS\Backend\Utility\BackendUtility;
use Webconsulting\WebconNewsletter\Backend\Labels;
use Webconsulting\WebconNewsletter\Configuration\PresetReader;
use Webconsulting\WebconNewsletter\Contract\CollectorInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\Candidate;
use Webconsulting\WebconNewsletter\Domain\Dto\CollectionResult;
use Webconsulting\WebconNewsletter\Domain\Dto\SourcePreset;
use Webconsulting\WebconNewsletter\Domain\Dto\SourceSelection;
use Webconsulting\WebconNewsletter\Domain\Enum\AgeDirection;
use Webconsulting\WebconNewsletter\Domain\Enum\SourceMode;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Repository\IssueRepository;
use Webconsulting\WebconNewsletter\Domain\Repository\ItemRepository;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * Step 2: which pages and news the issue is made of. The form is kept as five lists (fixed pages,
 * node pages, fixed news, news folders, presets) and stored as the issue's source selections.
 *
 * @phpstan-type Container array{depth: int, filter: bool, age: string, direction: string}
 * @phpstan-type Form array{pages: list<int>, nodes: array<int, Container>, news: list<int>, folders: array<int, Container>, presets: list<string>, other: list<SourceSelection>}
 */
readonly class ContentStep implements StepInterface
{
    private const string L = 'webcon_newsletter.wizard:step2.';
    private const string NEWS_TABLE = 'tx_news_domain_model_news';
    public const int ADVISED_ITEMS = 12;
    private const int MAX_AGE = 3650;

    public function __construct(
        private IssueRepository $issues,
        private ItemRepository $items,
        private CollectorInterface $collector,
        private PresetReader $presetReader,
        private Labels $labels,
    ) {}

    public function number(): int
    {
        return 2;
    }

    public function isComplete(WizardContext $context): bool
    {
        if ($context->issue === null) {
            return false;
        }
        $count = count($this->items->findByIssue($context->issue->uid, false));

        return $count > 0 && $count <= $context->masterData->maxItems;
    }

    public function view(WizardContext $context, array $input): array
    {
        $issue = $context->issue();
        $form = $input === [] ? $this->formOf($issue->sources) : $this->formFromInput($input);
        $presets = $this->presets($context);
        $selections = $this->selections($form, $presets);
        $hasNews = $this->hasNews($context);

        $variables = [
            'hasNews' => $hasNews,
            'pages' => array_map(fn(int $uid): array => $this->record('pages', $uid), $form['pages']),
            'nodes' => $this->containers('pages', $form['nodes']),
            'news' => array_map(fn(int $uid): array => $this->record(self::NEWS_TABLE, $uid), $form['news']),
            'folders' => $this->containers('pages', $form['folders']),
            'presets' => array_map(fn(SourcePreset $preset): array => [
                'key' => $preset->key,
                'label' => $this->labels->get($preset->label) ?: $preset->key,
                'summary' => $this->describe($preset->selection),
                'checked' => in_array($preset->key, $form['presets'], true),
                'problem' => $this->labels->get((string)$this->collector->presetProblem($context->site, $preset)),
            ], array_values($presets)),
            'issueDate' => $this->labels->date($issue->issueDate),
            'hash' => self::hash($selections),
            'other' => (string)json_encode(array_map(static fn(SourceSelection $selection): array => $selection->toArray(), $form['other'])),
            'collected' => false,
            'advised' => self::ADVISED_ITEMS,
            'max' => $context->masterData->maxItems,
        ];
        if ($selections === []) {
            return $variables;
        }

        $result = $this->collector->collect($issue, $selections);
        $existing = [];
        foreach ($this->items->findByIssue($issue->uid) as $item) {
            $existing[$item->key()] = !$item->excluded;
        }
        $listed = array_key_exists('listed', $input) ? Cast::strings($input['listed']) : null;
        $include = Cast::strings($input['include'] ?? []);
        $sourceLabels = [];
        foreach ($this->collector->sources($context->site) as $source) {
            $sourceLabels[$source->getIdentifier()] = $this->labels->get($source->getLabel());
        }
        $row = fn(Candidate $candidate): array => [
            'key' => $candidate->key(),
            'id' => 'include-' . str_replace(':', '-', $candidate->key()),
            'title' => $candidate->title !== '' ? $candidate->title : $this->labels->get(self::L . 'untitled'),
            'type' => $sourceLabels[$candidate->source] ?? $candidate->source,
            'date' => $this->labels->date($candidate->date),
            'origin' => $this->origin($candidate->origin, $presets),
            'checked' => $listed !== null && in_array($candidate->key(), $listed, true)
                ? in_array($candidate->key(), $include, true)
                : ($existing[$candidate->key()] ?? $candidate->isCheckedByDefault()),
            'earlier' => $candidate->earlierUse === null ? '' : $this->labels->get(self::L . 'earlier', [
                'name' => $candidate->earlierUse->issueTitle,
                'date' => $this->labels->date($candidate->earlierUse->issueDate),
            ]),
            'noIndex' => $candidate->noIndex,
            'reason' => $candidate->leftOutReason === null ? '' : $this->labels->get($candidate->leftOutReason->label()),
        ];
        $included = array_map($row, $result->included);
        $chosen = count(array_filter($included, static fn(array $entry): bool => $entry['checked']));

        return [
            ...$variables,
            'collected' => true,
            'included' => $included,
            'leftOut' => array_map($row, $result->leftOut),
            'chosen' => $chosen,
            'chosenText' => $this->labels->get(self::L . 'chosen', ['count' => $chosen, 'total' => count($included)]),
            'leftOutText' => $this->labels->get(self::L . 'leftOut.heading', ['count' => count($result->leftOut)]),
        ];
    }

    public function handle(WizardContext $context, string $action, string $argument, array $input): StepResult
    {
        $issue = $context->issue();
        $result = new StepResult($issue);
        $form = $this->formFromInput($input);

        if ($action === 'add') {
            [$kind, $uid] = $this->picked($input);
            $form = $this->add($form, $kind, $uid, $result);
            $result->focus = $uid > 0 ? 'row-' . $kind . '-' . $uid : '';
        } elseif ($action === 'remove') {
            [$kind, $uid] = [strtok($argument, ':') ?: '', (int)strtok(':')];
            if ($kind === 'pages' || $kind === 'news') {
                $form[$kind] = array_values(array_diff($form[$kind], [$uid]));
            } elseif ($kind === 'nodes' || $kind === 'folders') {
                unset($form[$kind][$uid]);
            }
            $result->focus = 'group-' . $kind;
        }

        foreach (['nodes', 'folders'] as $kind) {
            foreach ($form[$kind] as $uid => $container) {
                $age = trim($container['age']);
                if ($container['filter'] && (!ctype_digit($age) || (int)$age < 1 || (int)$age > self::MAX_AGE)) {
                    $result->error($kind . '-' . $uid . '-age', $this->labels->get(self::L . 'error.age', ['title' => $this->record('pages', $uid)['title'], 'max' => self::MAX_AGE]));
                }
            }
        }
        if ($result->errors !== []) {
            return $result;
        }

        $presets = $this->presets($context);
        $selections = $this->selections($form, $presets);
        $changed = self::hash($selections) !== Cast::string($input['hash'] ?? '');
        $issue = $result->issue = $this->issues->update($issue, ['sources' => $selections], $context->user);
        if ($action === 'add' || $action === 'remove') {
            // The lists follow when the editor asks for them: a half-made selection is not collected.
            $result->stay = true;

            return $result;
        }
        if ($selections === []) {
            $result->error('group-pages', $this->labels->get(self::L . 'error.noSources'));

            return $result;
        }

        $collection = $this->collector->collect($issue, $selections);
        $listed = $changed ? [] : Cast::strings($input['listed'] ?? []);
        $excluded = $this->excluded($issue, $collection, $listed, Cast::strings($input['include'] ?? []));
        $result->issue = $issue = $this->store($issue, $collection, $excluded, $context->user);
        $count = count($collection->included) - count($excluded);

        if ($action === 'collect') {
            $result->stay = true;
            $result->focus = 'collected';
        } elseif ($changed) {
            $result->stay = true;
            $result->focus = 'collected';
            $result->notice(StepResult::INFO, $this->labels->get(self::L . 'recollected'));
        }
        if ($collection->included === []) {
            $result->error('group-pages', $this->labels->get(self::L . 'error.nothingFound'));
        } elseif ($count === 0) {
            $result->error('collected', $this->labels->get(self::L . 'error.noneChosen'));
        } elseif ($count > $context->masterData->maxItems) {
            $result->error('collected', $this->labels->get(self::L . 'error.tooMany', ['count' => $count, 'max' => $context->masterData->maxItems]));
        } elseif ($count > self::ADVISED_ITEMS && $action !== 'collect') {
            $result->notice(StepResult::WARNING, $this->labels->get(self::L . 'warning.many', ['count' => $count, 'advised' => self::ADVISED_ITEMS]));
        }

        return $result;
    }

    /**
     * The rows the editor left out. A row that was not on the page keeps what it had, and a new one
     * starts the way the collector proposes: a record of an earlier issue is unchecked.
     *
     * @param list<string> $listed keys of the rows that were on the page
     * @param list<string> $include the checked ones among them
     *
     * @return list<string>
     */
    private function excluded(Issue $issue, CollectionResult $collection, array $listed, array $include): array
    {
        $existing = [];
        foreach ($this->items->findByIssue($issue->uid) as $item) {
            $existing[$item->key()] = $item->excluded;
        }
        $excluded = [];
        foreach ($collection->included as $candidate) {
            $key = $candidate->key();
            $out = in_array($key, $listed, true) ? !in_array($key, $include, true) : ($existing[$key] ?? !$candidate->isCheckedByDefault());
            if ($out) {
                $excluded[] = $key;
            }
        }

        return $excluded;
    }

    /**
     * Stores the collection, unless it is what the issue already has: writing withdraws an approval.
     *
     * @param list<string> $excluded
     */
    private function store(Issue $issue, CollectionResult $collection, array $excluded, int $user): Issue
    {
        $before = [];
        foreach ($this->items->findByIssue($issue->uid) as $item) {
            $before[$item->key()] = [$item->excluded, $item->url, $item->origin];
        }
        $after = [];
        foreach ($collection->included as $candidate) {
            $after[$candidate->key()] = [in_array($candidate->key(), $excluded, true), $candidate->url, $candidate->origin];
        }
        ksort($before);
        ksort($after);
        if ($before !== $after) {
            $this->items->saveCandidates($issue, $collection->included, $excluded, $user);
        }

        return $this->issues->find($issue->uid) ?? $issue;
    }

    /**
     * @param list<SourceSelection> $sources
     *
     * @return Form
     */
    private function formOf(array $sources): array
    {
        $form = ['pages' => [], 'nodes' => [], 'news' => [], 'folders' => [], 'presets' => [], 'other' => []];
        foreach ($sources as $selection) {
            $container = [
                'depth' => $selection->depth,
                'filter' => $selection->ageDays !== null,
                // 30 days is the suggestion an editor sees when switching the filter on.
                'age' => $selection->ageDays === null ? '30' : (string)$selection->ageDays,
                'direction' => $selection->direction->value,
            ];
            if ($selection->preset !== '') {
                $form['presets'][] = $selection->preset;
            } elseif ($selection->source === 'pages' && $selection->mode === SourceMode::Fixed) {
                array_push($form['pages'], ...$selection->uids);
            } elseif ($selection->source === 'pages') {
                $form['nodes'] += array_fill_keys($selection->uids, $container);
            } elseif ($selection->source === 'news' && $selection->mode === SourceMode::Fixed) {
                array_push($form['news'], ...$selection->uids);
            } elseif ($selection->source === 'news') {
                $form['folders'] += array_fill_keys($selection->uids, $container);
            } else {
                $form['other'][] = $selection;
            }
        }

        return $form;
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return Form
     */
    private function formFromInput(array $input): array
    {
        $containers = static function (mixed $rows, int $depth): array {
            $result = [];
            foreach (Cast::map($rows) as $uid => $row) {
                $row = Cast::map($row);
                if ((int)$uid > 0) {
                    $result[(int)$uid] = [
                        'depth' => max(0, min(4, Cast::int($row['depth'] ?? $depth, $depth))),
                        'filter' => Cast::bool($row['filter'] ?? false),
                        'age' => trim(Cast::string($row['age'] ?? '')),
                        'direction' => (AgeDirection::tryFrom(Cast::string($row['direction'] ?? '')) ?? AgeDirection::Newer)->value,
                    ];
                }
            }

            return $result;
        };

        return [
            'pages' => Cast::uids($input['pages'] ?? []),
            'nodes' => $containers($input['nodes'] ?? [], 1),
            'news' => Cast::uids($input['news'] ?? []),
            'folders' => $containers($input['folders'] ?? [], 0),
            'presets' => Cast::strings($input['presets'] ?? []),
            // Lines of a source this form has no fields for stay as they are.
            'other' => array_map(SourceSelection::fromArray(...), Cast::listOfMaps(json_decode(Cast::string($input['other'] ?? '[]'), true))),
        ];
    }

    /**
     * @param Form $form
     * @param array<string, SourcePreset> $presets
     *
     * @return list<SourceSelection>
     */
    private function selections(array $form, array $presets): array
    {
        $selections = [];
        if ($form['pages'] !== []) {
            $selections[] = new SourceSelection('pages', SourceMode::Fixed, $form['pages']);
        }
        $containers = static function (array $rows, string $source): array {
            $result = [];
            foreach ($rows as $uid => $container) {
                $result[] = new SourceSelection(
                    $source,
                    SourceMode::Container,
                    [$uid],
                    $source === 'pages' ? max(1, $container['depth']) : $container['depth'],
                    $container['filter'] && ctype_digit($container['age']) ? (int)$container['age'] : null,
                    AgeDirection::from($container['direction']),
                );
            }

            return $result;
        };
        array_push($selections, ...$containers($form['nodes'], 'pages'));
        if ($form['news'] !== []) {
            $selections[] = new SourceSelection('news', SourceMode::Fixed, $form['news']);
        }
        array_push($selections, ...$containers($form['folders'], 'news'));
        foreach ($form['presets'] as $key) {
            if (isset($presets[$key])) {
                $selections[] = $presets[$key]->selection;
            }
        }

        return [...$selections, ...$form['other']];
    }

    /**
     * @param Form $form
     *
     * @return Form
     */
    private function add(array $form, string $kind, int $uid, StepResult $result): array
    {
        $table = $kind === 'news' ? self::NEWS_TABLE : 'pages';
        if ($uid <= 0 || BackendUtility::getRecord($table, $uid, 'uid') === null) {
            $result->error('group-' . $kind, $this->labels->get(self::L . 'error.pick'));

            return $form;
        }
        if ($kind === 'pages' || $kind === 'news') {
            $form[$kind] = array_values(array_unique([...$form[$kind], $uid]));
        } elseif ($kind === 'nodes') {
            $form['nodes'][$uid] ??= ['depth' => 1, 'filter' => false, 'age' => '30', 'direction' => AgeDirection::Newer->value];
        } elseif ($kind === 'folders') {
            $form['folders'][$uid] ??= ['depth' => 0, 'filter' => false, 'age' => '30', 'direction' => AgeDirection::Newer->value];
        }

        return $form;
    }

    /**
     * What the record browser handed over: the list it is for and "pages_12".
     *
     * @param array<string, mixed> $input
     *
     * @return array{string, int}
     */
    private function picked(array $input): array
    {
        $kind = Cast::string($input['add_kind'] ?? '');
        $value = Cast::string($input['add_value'] ?? '');
        $position = strrpos($value, '_');

        return [in_array($kind, ['pages', 'nodes', 'news', 'folders'], true) ? $kind : '', (int)substr($value, $position === false ? 0 : $position + 1)];
    }

    /**
     * @return array{uid: int, title: string, path: string, gone: bool}
     */
    private function record(string $table, int $uid): array
    {
        $row = BackendUtility::getRecord($table, $uid);
        $title = trim(Cast::string($row['title'] ?? ''));
        $pid = Cast::int($row['pid'] ?? 0);

        return [
            'uid' => $uid,
            'title' => $row === null ? $this->labels->get(self::L . 'gone', ['uid' => $uid]) : ($title !== '' ? $title : $this->labels->get(self::L . 'untitled')),
            'path' => $row === null || $pid === 0 ? '' : trim(Cast::string(BackendUtility::getRecordPath($pid, '1=1', 60)), '/'),
            'gone' => $row === null,
        ];
    }

    /**
     * @param array<int, Container> $containers
     *
     * @return list<array<string, mixed>>
     */
    private function containers(string $table, array $containers): array
    {
        $rows = [];
        foreach ($containers as $uid => $container) {
            $rows[] = [...$this->record($table, $uid), ...$container];
        }

        return $rows;
    }

    /**
     * @return array<string, SourcePreset>
     */
    private function presets(WizardContext $context): array
    {
        $presets = [];
        foreach ($this->presetReader->forSite($context->site) as $preset) {
            $presets[$preset->key] = $preset;
        }

        return $presets;
    }

    private function hasNews(WizardContext $context): bool
    {
        foreach ($this->collector->sources($context->site) as $source) {
            if ($source->getIdentifier() === 'news') {
                return true;
            }
        }

        return false;
    }

    /** "3 pages, 2 levels below, newer than 30 days": what a preset collects, in one line. */
    private function describe(SourceSelection $selection): string
    {
        $parts = [$this->labels->get(self::L . 'preset.' . ($selection->mode === SourceMode::Fixed ? 'fixed' : 'container'), [
            'count' => count($selection->uids),
            'source' => $selection->source,
        ])];
        if ($selection->mode === SourceMode::Container && $selection->source === 'pages') {
            $parts[] = $this->labels->get(self::L . 'preset.depth', ['depth' => max(1, $selection->depth)]);
        }
        if ($selection->mode === SourceMode::Container && $selection->ageDays !== null) {
            $parts[] = $this->labels->get(self::L . 'preset.' . $selection->direction->value, ['days' => $selection->ageDays]);
        }

        return implode(', ', $parts);
    }

    /**
     * @param array<string, SourcePreset> $presets
     */
    private function origin(string $origin, array $presets): string
    {
        [$kind, $reference] = [strtok($origin, ':') ?: '', (string)strtok('')];

        return match ($kind) {
            'node' => $this->labels->get(self::L . 'origin.node', ['title' => $this->record('pages', (int)$reference)['title']]),
            'folder' => $this->labels->get(self::L . 'origin.folder', ['title' => $this->record('pages', (int)$reference)['title']]),
            'preset' => $this->labels->get(self::L . 'origin.preset', ['label' => isset($presets[$reference]) ? ($this->labels->get($presets[$reference]->label) ?: $reference) : $reference]),
            default => $this->labels->get(self::L . 'origin.fixed'),
        };
    }

    /**
     * @param list<SourceSelection> $selections
     */
    private static function hash(array $selections): string
    {
        return substr(hash('sha256', (string)json_encode(array_map(static fn(SourceSelection $selection): array => $selection->toArray(), $selections))), 0, 16);
    }
}
