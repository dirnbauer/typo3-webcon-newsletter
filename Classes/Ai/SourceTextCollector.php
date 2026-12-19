<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Ai;

use TYPO3\CMS\Backend\View\BackendLayoutView;
use TYPO3\CMS\Core\Site\SiteFinder;
use Webconsulting\WebconNewsletter\Domain\Dto\IssueContext;
use Webconsulting\WebconNewsletter\Domain\Dto\SourceText;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Model\IssueItem;
use Webconsulting\WebconNewsletter\Email\EmailDocumentFactory;
use Webconsulting\WebconNewsletter\Source\SourceRegistry;
use Webconsulting\WebconNewsletter\Source\VisibilityGuard;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * Reads what a visitor can read about an item, in the language of the issue. It leaves the house, so
 * it has to be public now, not only when the mail goes out.
 */
readonly class SourceTextCollector
{
    private const int MAX_LENGTH = 6000;

    /** Their bodytext is code or a setting, not a text. */
    private const array TYPES_WITHOUT_TEXT = ['html', 'list', 'shortcut', 'div'];

    /** Value of "header_layout" that hides the header. */
    private const string HIDDEN_HEADER = '100';

    /** Columns that name the element another one is placed in: EXT:container and Content Blocks. */
    private const array PARENT_COLUMNS = ['tx_container_parent', 'foreign_table_parent_uid'];

    public function __construct(
        private SourceRegistry $registry,
        private VisibilityGuard $guard,
        private SiteFinder $siteFinder,
        private BackendLayoutView $backendLayoutView,
    ) {}

    /** The issue's site and language, for a visitor of this moment. */
    public function context(Issue $issue): IssueContext
    {
        $site = $this->siteFinder->getSiteByIdentifier($issue->siteIdentifier);

        return new IssueContext($site, $site->getLanguageById($issue->languageId), $issue->issueDate, new \DateTimeImmutable());
    }

    /**
     * @return SourceText|null null when the record is not public
     */
    public function collect(IssueItem $item, IssueContext $context): ?SourceText
    {
        $candidate = $this->registry->get($context->site, $item->source)?->recheck($item->recordTable, $item->recordUid, $context);
        if ($candidate === null || $candidate->leftOutReason !== null) {
            return null;
        }
        $languageId = $context->language->getLanguageId();
        $row = $this->guard->row($item->recordTable, $item->recordUid) ?? [];
        $row = $this->guard->translation($item->recordTable, $row, $languageId) ?? $row;
        $parts = match ($item->recordTable) {
            'pages' => [$row['abstract'] ?? '', $row['description'] ?? '', ...$this->contentOfPage($item->recordUid, $context)],
            'tx_news_domain_model_news' => [$row['teaser'] ?? '', $row['bodytext'] ?? ''],
            // A source of another extension: what it shows itself.
            default => [$candidate->text],
        };
        $parts = array_map(static fn(mixed $part): string => EmailDocumentFactory::excerpt(Cast::string($part), self::MAX_LENGTH), $parts);

        return new SourceText($candidate->title, mb_substr(implode("\n", array_unique(array_filter($parts, static fn(string $part): bool => $part !== ''))), 0, self::MAX_LENGTH));
    }

    /**
     * Headers and texts of the elements a visitor sees, in the order of the page.
     *
     * @return list<string>
     */
    private function contentOfPage(int $pageUid, IssueContext $context): array
    {
        $page = $this->guard->row('pages', $pageUid) ?? [];
        if (Cast::int($page['content_from_pid'] ?? 0) !== 0) {
            // It shows the elements of another page, which has a visibility of its own.
            return [];
        }
        $elements = [];
        foreach ($this->guard->rows('tt_content', 'pid', [$pageUid], 'sorting') as $element) {
            $elements[Cast::int($element['uid'])] = $element;
        }
        $columns = $this->backendLayoutView->getBackendLayoutForPage($pageUid)->getColumnPositionNumbers();
        $texts = [];
        foreach ($elements as $element) {
            if (!in_array(Cast::int($element['sys_language_uid']), [$context->language->getLanguageId(), -1], true)
                || in_array($element['CType'], self::TYPES_WITHOUT_TEXT, true)
                || !$this->isShown($element, $elements, $columns, $context)
            ) {
                continue;
            }
            if (Cast::string($element['header_layout'] ?? '') !== self::HIDDEN_HEADER) {
                $texts[] = Cast::string($element['header'] ?? '');
            }
            $texts[] = Cast::string($element['bodytext'] ?? '');
        }

        return $texts;
    }

    /**
     * An element is gone for visitors with the element it translates and with the one it is placed in.
     *
     * @param array<string, mixed> $element
     * @param array<int, array<string, mixed>> $elements all of the page
     * @param array<int|string, mixed> $columns those the page layout shows
     * @param list<int> $seen
     */
    private function isShown(array $element, array $elements, array $columns, IssueContext $context, array $seen = []): bool
    {
        $uid = Cast::int($element['uid']);
        if (in_array($uid, $seen, true) || $this->guard->recordReason($element, $context) !== null) {
            return false;
        }
        $seen[] = $uid;
        $nested = false;
        foreach (['l18n_parent', ...self::PARENT_COLUMNS] as $column) {
            $parent = Cast::int($element[$column] ?? 0);
            if ($parent === 0) {
                continue;
            }
            if (!isset($elements[$parent]) || !$this->isShown($elements[$parent], $elements, $columns, $context, $seen)) {
                return false;
            }
            $nested = $nested || $column !== 'l18n_parent';
        }

        return $nested || in_array(Cast::int($element['colPos'] ?? 0), array_map(Cast::int(...), $columns), true);
    }
}
