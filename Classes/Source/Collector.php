<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Source;

use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use Webconsulting\WebconNewsletter\Contract\CollectorInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\Candidate;
use Webconsulting\WebconNewsletter\Domain\Dto\CollectionResult;
use Webconsulting\WebconNewsletter\Domain\Dto\IssueContext;
use Webconsulting\WebconNewsletter\Domain\Dto\SourcePreset;
use Webconsulting\WebconNewsletter\Domain\Dto\SourceQuery;
use Webconsulting\WebconNewsletter\Domain\Dto\SourceSelection;
use Webconsulting\WebconNewsletter\Domain\Enum\LeftOutReason;
use Webconsulting\WebconNewsletter\Domain\Enum\SourceMode;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Model\IssueItem;
use Webconsulting\WebconNewsletter\Event\AfterCandidatesCollectedEvent;
use Webconsulting\WebconNewsletter\Support\Cast;

#[AsAlias(CollectorInterface::class)]
readonly class Collector implements CollectorInterface
{
    public function __construct(
        private SourceRegistry $registry,
        private EarlierIssueLookup $earlierIssues,
        private VisibilityGuard $guard,
        private SiteFinder $siteFinder,
        private EventDispatcherInterface $eventDispatcher,
    ) {}

    public function collect(Issue $issue, array $selections): CollectionResult
    {
        $context = $this->context($issue);
        $candidates = [];
        foreach ($selections as $selection) {
            array_push($candidates, ...$this->fromSelection($selection, $context));
        }
        $event = new AfterCandidatesCollectedEvent($issue, $candidates);
        $this->eventDispatcher->dispatch($event);

        $included = $leftOut = [];
        foreach ($event->getCandidates() as $candidate) {
            $key = $candidate->key();
            if (isset($included[$key])) {
                $leftOut[] = $candidate->leftOut(LeftOutReason::Duplicate);
            } elseif ($candidate->isIncluded()) {
                $included[$key] = $candidate;
            } else {
                // Found twice and left out twice is one row.
                $leftOut[$key] ??= $candidate;
            }
        }
        $earlier = $this->earlierIssues->find($issue, array_values($included));

        return new CollectionResult(
            array_values(array_map(static fn(Candidate $candidate): Candidate => $candidate->withEarlierUse($earlier[$candidate->key()] ?? null), $included)),
            array_values($leftOut),
        );
    }

    public function recheck(Issue $issue, IssueItem $item): ?Candidate
    {
        $context = $this->context($issue);

        return $this->registry->get($context->site, $item->source)
            ?->recheck($item->recordTable, $item->recordUid, $context)
            ?->withOrigin($item->origin);
    }

    public function presetProblem(Site $site, SourcePreset $preset): ?string
    {
        $selection = $preset->selection;
        $source = $this->registry->get($site, $selection->source);
        if ($source === null) {
            return 'webcon_newsletter.sources:preset.unknownSource';
        }
        if ($selection->uids === []) {
            return 'webcon_newsletter.sources:preset.empty';
        }
        if ($selection->mode === SourceMode::Container) {
            $pages = array_filter($this->guard->rows('pages', 'uid', $selection->uids), static fn(array $page): bool => !Cast::bool($page['deleted']));

            return $pages === [] ? 'webcon_newsletter.sources:preset.pagesGone' : null;
        }
        $now = new \DateTimeImmutable();
        $candidates = $source->collect(self::query($selection, new IssueContext($site, $site->getDefaultLanguage(), $now, $now), $selection->uids));
        // Not translated or not published yet depends on the issue. Gone or hidden does not.
        $usable = array_filter($candidates, static fn(Candidate $candidate): bool => $candidate->leftOutReason !== LeftOutReason::Hidden);

        return $usable === [] ? 'webcon_newsletter.sources:preset.recordsGone' : null;
    }

    public function sources(Site $site): array
    {
        return $this->registry->forSite($site);
    }

    /**
     * @return list<Candidate>
     */
    private function fromSelection(SourceSelection $selection, IssueContext $context): array
    {
        $source = $this->registry->get($context->site, $selection->source);
        if ($source === null) {
            return [];
        }
        // Page by page, so each row can say which one it came from.
        $parts = $selection->mode === SourceMode::Container ? array_map(static fn(int $uid): array => [$uid], $selection->uids) : [$selection->uids];
        $candidates = [];
        foreach ($parts as $uids) {
            $origin = match (true) {
                $selection->preset !== '' => 'preset:' . $selection->preset,
                $selection->mode === SourceMode::Fixed => 'fixed',
                default => ($selection->source === PagesSource::IDENTIFIER ? 'node:' : 'folder:') . ($uids[0] ?? 0),
            };
            foreach ($source->collect(self::query($selection, $context, $uids)) as $candidate) {
                $candidates[] = $candidate->withOrigin(mb_substr($origin, 0, 64));
            }
        }

        return $candidates;
    }

    /**
     * @param list<int> $uids
     */
    private static function query(SourceSelection $selection, IssueContext $context, array $uids): SourceQuery
    {
        return new SourceQuery(
            $context->site,
            $context->language,
            $selection->mode,
            $uids,
            $selection->depth,
            $selection->ageDays,
            $selection->direction,
            $context->issueDate,
            $context->sendDate,
            $selection->options,
        );
    }

    private function context(Issue $issue): IssueContext
    {
        $site = $this->siteFinder->getSiteByIdentifier($issue->siteIdentifier);

        return new IssueContext($site, $site->getLanguageById($issue->languageId), $issue->issueDate, $issue->plannedSendDate());
    }
}
