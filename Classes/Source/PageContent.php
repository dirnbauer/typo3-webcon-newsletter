<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Source;

use TYPO3\CMS\Backend\View\BackendLayoutView;
use Webconsulting\WebconNewsletter\Domain\Dto\IssueContext;
use Webconsulting\WebconNewsletter\Support\Cast;

/** The same visibility and language checks for article text and pictures. */
readonly class PageContent
{
    /** Columns that name the element another one is placed in: EXT:container and Content Blocks. */
    private const array PARENT_COLUMNS = ['tx_container_parent', 'foreign_table_parent_uid'];

    public function __construct(
        private VisibilityGuard $guard,
        private BackendLayoutView $backendLayoutView,
    ) {}

    /** @return iterable<array<string, mixed>> */
    public function visible(int $pageUid, IssueContext $context): iterable
    {
        $page = $this->guard->row('pages', $pageUid) ?? [];
        if (Cast::int($page['content_from_pid'] ?? 0) !== 0) {
            // It shows the elements of another page, which has a visibility of its own.
            return;
        }
        $elements = [];
        foreach ($this->guard->rows('tt_content', 'pid', [$pageUid], 'sorting') as $element) {
            $elements[Cast::int($element['uid'])] = $element;
        }
        $columns = $this->backendLayoutView->getBackendLayoutForPage($pageUid)->getColumnPositionNumbers();
        foreach ($elements as $element) {
            if (!in_array(Cast::int($element['sys_language_uid']), [$context->language->getLanguageId(), -1], true)
                || !$this->isShown($element, $elements, $columns, $context)
            ) {
                continue;
            }
            yield $element;
        }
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
