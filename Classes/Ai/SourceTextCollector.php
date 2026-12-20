<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Ai;

use TYPO3\CMS\Core\Site\SiteFinder;
use Webconsulting\WebconNewsletter\Domain\Dto\IssueContext;
use Webconsulting\WebconNewsletter\Domain\Dto\SourceText;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Model\IssueItem;
use Webconsulting\WebconNewsletter\Email\EmailDocumentFactory;
use Webconsulting\WebconNewsletter\Source\PageContent;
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

    public function __construct(
        private SourceRegistry $registry,
        private VisibilityGuard $guard,
        private SiteFinder $siteFinder,
        private PageContent $content,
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
        $texts = [];
        foreach ($this->content->visible($pageUid, $context) as $element) {
            if (in_array($element['CType'], self::TYPES_WITHOUT_TEXT, true)) {
                continue;
            }
            if (Cast::string($element['header_layout'] ?? '') !== self::HIDDEN_HEADER) {
                $texts[] = Cast::string($element['header'] ?? '');
            }
            $texts[] = Cast::string($element['bodytext'] ?? '');
        }

        return $texts;
    }
}
