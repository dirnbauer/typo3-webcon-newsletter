<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Source;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Configuration\MasterDataFactory;
use Webconsulting\WebconNewsletter\Contract\ContentSourceInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\Candidate;
use Webconsulting\WebconNewsletter\Domain\Dto\IssueContext;
use Webconsulting\WebconNewsletter\Domain\Dto\SourceQuery;
use Webconsulting\WebconNewsletter\Domain\Enum\LeftOutReason;
use Webconsulting\WebconNewsletter\Domain\Enum\SourceMode;
use Webconsulting\WebconNewsletter\Domain\Enum\TextSource;
use Webconsulting\WebconNewsletter\Email\EmailDocumentFactory;
use Webconsulting\WebconNewsletter\Support\Cast;

/** Pages picked one by one, or the subpages of a node page. */
#[AsTaggedItem(priority: 200)]
readonly class PagesSource implements ContentSourceInterface
{
    public const string IDENTIFIER = 'pages';
    private const int MAX_DEPTH = 4;
    private const int TEXT_LENGTH = 400;

    public function __construct(
        private VisibilityGuard $guard,
        private UrlBuilder $urlBuilder,
        private ImageFinder $images,
        private PageContent $content,
        private MasterDataFactory $masterDataFactory,
    ) {}

    public function getIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    public function getLabel(): string
    {
        return 'webcon_newsletter.sources:pages';
    }

    public function isAvailable(Site $site): bool
    {
        return true;
    }

    public function collect(SourceQuery $query): array
    {
        $pages = $query->mode === SourceMode::Fixed
            ? array_values(array_filter($this->guard->rows('pages', 'uid', $query->uids), static fn(array $page): bool => Cast::int($page['sys_language_uid']) === 0))
            : $this->subpages($query->uids, max(1, min(self::MAX_DEPTH, $query->depth)));
        $context = $query->context();
        $candidates = [];
        foreach ($pages as $page) {
            if (AgeFilter::accepts($query, self::date($page))) {
                $candidates[] = $this->candidate($page, $context);
            }
        }

        return $candidates;
    }

    public function recheck(string $table, int $uid, IssueContext $context): ?Candidate
    {
        $page = $table === 'pages' ? $this->guard->row('pages', $uid) : null;

        return $page === null || Cast::bool($page['deleted']) ? null : $this->candidate($page, $context);
    }

    /**
     * Below the nodes, not the nodes themselves, in the order of the page tree.
     *
     * @param list<int> $parents
     *
     * @return list<array<string, mixed>>
     */
    private function subpages(array $parents, int $depth): array
    {
        $pages = [];
        foreach ($this->guard->rows('pages', 'pid', $parents, 'sorting') as $page) {
            if (Cast::bool($page['deleted']) || Cast::int($page['sys_language_uid']) !== 0) {
                continue;
            }
            $pages[] = $page;
            if ($depth > 1) {
                array_push($pages, ...$this->subpages([Cast::int($page['uid'])], $depth - 1));
            }
        }

        return $pages;
    }

    /**
     * @param array<string, mixed> $page
     */
    private function candidate(array $page, IssueContext $context): Candidate
    {
        $uid = Cast::int($page['uid']);
        $languageId = $context->language->getLanguageId();
        $translation = $this->guard->translation('pages', $page, $languageId);
        $shown = $translation ?? $page;
        $candidate = new Candidate(self::IDENTIFIER, 'pages', $uid, Cast::string($shown['title']), date: self::date($page));

        $reason = $this->guard->pageReason($page, $context)
            ?? (in_array(Cast::int($page['doktype']), $this->masterDataFactory->forSite($context->site)->pageDoktypes, true) ? null : LeftOutReason::NotAContentPage)
            ?? $this->guard->translationReason($translation, $context)
            // "Hide default language of page".
            ?? ($languageId === 0 && (Cast::int($page['l18n_cfg']) & 1) === 1 ? LeftOutReason::NoTranslation : null);
        if ($reason !== null) {
            return $candidate->leftOut($reason);
        }
        $url = $this->urlBuilder->page($context->site, $context->language, $uid);
        if ($url === null) {
            return $candidate->leftOut(LeftOutReason::NoPublicUrl);
        }
        [$text, $textSource] = self::text($shown);

        return new Candidate(
            source: self::IDENTIFIER,
            table: 'pages',
            uid: $uid,
            title: Cast::string($shown['title']),
            text: $text,
            textSource: $textSource,
            url: $url,
            date: self::date($page),
            imageFileUid: $this->image(Cast::int($shown['uid']), $uid, $context),
            noIndex: Cast::bool($shown['no_index'] ?? 0),
        );
    }

    private function image(int $translated, int $page, IssueContext $context): int
    {
        $image = $this->images->first('pages', 'media', [$translated, $page]);
        if ($image > 0) {
            return $image;
        }
        foreach ($this->content->visible($page, $context) as $element) {
            foreach (['hero_image', 'image', 'assets', 'media'] as $field) {
                if (Cast::int($element[$field] ?? 0) > 0) {
                    $image = $this->images->first('tt_content', $field, [Cast::int($element['uid'])]);
                    if ($image > 0) {
                        return $image;
                    }
                }
            }
        }

        return 0;
    }

    /**
     * @param array<string, mixed> $page
     *
     * @return array{string, TextSource}
     */
    private static function text(array $page): array
    {
        foreach (['abstract' => TextSource::Abstract, 'description' => TextSource::Description] as $field => $source) {
            $text = EmailDocumentFactory::excerpt(Cast::string($page[$field] ?? ''), self::TEXT_LENGTH);
            if ($text !== '') {
                return [$text, $source];
            }
        }

        return ['', TextSource::None];
    }

    /**
     * "Last update" where an editor set it, otherwise the day the page was made.
     *
     * @param array<string, mixed> $page
     */
    private static function date(array $page): \DateTimeImmutable
    {
        return Cast::time($page['lastUpdated'] ?? 0) ?? Cast::time($page['crdate'] ?? 0) ?? new \DateTimeImmutable('@0');
    }
}
