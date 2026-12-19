<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Source;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use TYPO3\CMS\Core\LinkHandling\Exception\UnknownLinkHandlerException;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\Package\PackageManager;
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

/**
 * Records of georgringer/news, picked one by one or by folder. Reads the table only, so the class
 * needs nothing of the extension and is there without it, as "not available".
 */
#[AsTaggedItem(priority: 100)]
readonly class NewsSource implements ContentSourceInterface
{
    public const string IDENTIFIER = 'news';
    private const string TABLE = 'tx_news_domain_model_news';
    private const string TYPE_PAGE = '1';
    private const string TYPE_EXTERNAL = '2';
    private const int MAX_DEPTH = 4;
    private const int TEXT_LENGTH = 400;
    private const int EXCERPT_LENGTH = 300;

    public function __construct(
        private VisibilityGuard $guard,
        private UrlBuilder $urlBuilder,
        private ImageFinder $images,
        private MasterDataFactory $masterDataFactory,
        private PackageManager $packageManager,
        private LinkService $linkService,
    ) {}

    public function getIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    public function getLabel(): string
    {
        return 'webcon_newsletter.sources:news';
    }

    public function isAvailable(Site $site): bool
    {
        return $this->packageManager->isPackageActive('news');
    }

    public function collect(SourceQuery $query): array
    {
        $languageId = $query->language->getLanguageId();
        if ($query->mode === SourceMode::Fixed) {
            $rows = $this->guard->rows(self::TABLE, 'uid', $query->uids);
        } else {
            $folders = $this->folders($query->uids, max(0, min(self::MAX_DEPTH, $query->depth)));
            $rows = array_filter(
                $this->guard->rows(self::TABLE, 'pid', $folders, 'datetime', 'DESC'),
                // A record of another language that translates nothing belongs to that language's readers.
                static fn(array $row): bool => !Cast::bool($row['deleted']) && Cast::int($row['l10n_parent']) === 0
                    && in_array(Cast::int($row['sys_language_uid']), [-1, 0, $languageId], true),
            );
            // The newest first, whichever folder it is in.
            usort($rows, static fn(array $a, array $b): int => Cast::int($b['datetime']) <=> Cast::int($a['datetime']));
        }
        $context = $query->context();
        $candidates = [];
        foreach ($rows as $row) {
            if (AgeFilter::accepts($query, self::date($row))) {
                $candidates[] = $this->candidate($row, $context);
            }
        }

        return $candidates;
    }

    public function recheck(string $table, int $uid, IssueContext $context): ?Candidate
    {
        $row = $table === self::TABLE && $this->isAvailable($context->site) ? $this->guard->row(self::TABLE, $uid) : null;

        return $row === null || Cast::bool($row['deleted']) ? null : $this->candidate($row, $context);
    }

    /**
     * @param list<int> $uids
     *
     * @return list<int> the folders and those below them
     */
    private function folders(array $uids, int $depth): array
    {
        $folders = $level = $uids;
        for (; $depth > 0 && $level !== []; $depth--) {
            $below = array_filter(
                $this->guard->rows('pages', 'pid', $level, 'sorting'),
                static fn(array $page): bool => !Cast::bool($page['deleted']) && Cast::int($page['sys_language_uid']) === 0,
            );
            $level = array_values(array_map(static fn(array $page): int => Cast::int($page['uid']), $below));
            array_push($folders, ...$level);
        }

        return array_values(array_unique($folders));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function candidate(array $row, IssueContext $context): Candidate
    {
        $uid = Cast::int($row['uid']);
        $translation = $this->guard->translation(self::TABLE, $row, $context->language->getLanguageId());
        $shown = $translation ?? $row;
        $candidate = new Candidate(self::IDENTIFIER, self::TABLE, $uid, Cast::string($shown['title']), date: self::date($row));

        $reason = $this->guard->recordReason($row, $context) ?? $this->guard->translationReason($translation, $context);
        if ($reason !== null) {
            return $candidate->leftOut($reason);
        }
        $url = $this->url($shown, $uid, $context);
        if ($url instanceof LeftOutReason) {
            return $candidate->leftOut($url);
        }
        [$text, $textSource] = self::text($shown);

        return new Candidate(
            source: self::IDENTIFIER,
            table: self::TABLE,
            uid: $uid,
            title: Cast::string($shown['title']),
            text: $text,
            textSource: $textSource,
            url: $url,
            date: self::date($row),
            imageFileUid: $this->images->first(self::TABLE, 'fal_media', [Cast::int($shown['uid']), $uid]),
        );
    }

    /**
     * The record's page, or where a record of type "internal page" or "external URL" points to.
     *
     * @param array<string, mixed> $row
     */
    private function url(array $row, int $uid, IssueContext $context): string|LeftOutReason
    {
        $type = Cast::string($row['type'] ?? '');
        if ($type === self::TYPE_EXTERNAL) {
            $url = trim(Cast::string($row['externalurl'] ?? ''));

            return UrlBuilder::isPublic($url) ? $url : LeftOutReason::NoPublicUrl;
        }
        if ($type === self::TYPE_PAGE) {
            return $this->pageUrl($this->linkedPage(Cast::string($row['internalurl'] ?? '')), [], $context) ?? LeftOutReason::NoPublicUrl;
        }
        $detailPage = $this->masterDataFactory->forSite($context->site)->newsDetailPid;
        if ($detailPage === 0) {
            return LeftOutReason::NoDetailPage;
        }
        $arguments = ['tx_news_pi1' => ['controller' => 'News', 'action' => 'detail', 'news' => $uid]];

        return $this->pageUrl($detailPage, $arguments, $context) ?? LeftOutReason::NoPublicUrl;
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function pageUrl(int $pageUid, array $arguments, IssueContext $context): ?string
    {
        $page = $pageUid > 0 ? $this->guard->row('pages', $pageUid) : null;
        if ($page === null
            || $this->guard->pageReason($page, $context) !== null
            || $this->guard->translationReason($this->guard->translation('pages', $page, $context->language->getLanguageId()), $context) !== null
        ) {
            return null;
        }

        return $this->urlBuilder->page($context->site, $context->language, $pageUid, $arguments);
    }

    private function linkedPage(string $link): int
    {
        if (is_numeric(trim($link))) {
            return Cast::int($link);
        }
        try {
            return Cast::int($this->linkService->resolve(trim($link))['pageuid'] ?? 0);
        } catch (UnknownLinkHandlerException) {
            return 0;
        }
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{string, TextSource}
     */
    private static function text(array $row): array
    {
        $teaser = EmailDocumentFactory::excerpt(Cast::string($row['teaser'] ?? ''), self::TEXT_LENGTH);
        if ($teaser !== '') {
            return [$teaser, TextSource::Teaser];
        }
        $excerpt = EmailDocumentFactory::excerpt(Cast::string($row['bodytext'] ?? ''), self::EXCERPT_LENGTH);

        return [$excerpt, $excerpt === '' ? TextSource::None : TextSource::Excerpt];
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function date(array $row): \DateTimeImmutable
    {
        return Cast::time($row['datetime'] ?? 0) ?? Cast::time($row['crdate'] ?? 0) ?? new \DateTimeImmutable('@0');
    }
}
