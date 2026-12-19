<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup\Page;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Domain\RecordInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Frontend\ContentObject\Event\ModifyRecordsAfterFetchingContentEvent;
use TYPO3\CMS\Frontend\Event\AfterContentHasBeenFetchedEvent;
use TYPO3\CMS\Frontend\Event\BeforePageCacheIdentifierIsHashedEvent;
use TYPO3\CMS\Frontend\Page\PageInformation;
use Webconsulting\WebconNewsletter\Contract\TransportFactoryInterface;
use Webconsulting\WebconNewsletter\Domain\Enum\StatusPage;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * An element that links to the demo confirmation belongs to the dry run: with a live transport it is
 * not shown, wherever an editor put it. The page is cached once per transport.
 */
readonly class DemoNotice
{
    /** The demo button opens any page of the site with this, and ConfirmEndpoint answers. */
    public const string PARAMETER = 'newsletter-demo';
    public const string QUERY = self::PARAMETER . '=1';

    public function __construct(
        private TransportFactoryInterface $transportFactory,
        private StatusPageResolver $statusPageResolver,
    ) {}

    /** Page templates with content areas (PAGEVIEW). */
    #[AsEventListener('webcon-newsletter/demo-notice-areas')]
    public function removeFromAreas(AfterContentHasBeenFetchedEvent $event): void
    {
        foreach ($event->groupedContent as $name => $area) {
            $records = is_array($area) && is_array($area['records'] ?? null) ? $area['records'] : null;
            if ($records !== null) {
                $event->groupedContent[$name]['records'] = $this->filter($records, $event->request);
            }
        }
    }

    /** Page templates that render content with the CONTENT object. */
    #[AsEventListener('webcon-newsletter/demo-notice-content')]
    public function removeFromContent(ModifyRecordsAfterFetchingContentEvent $event): void
    {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        if ($request instanceof ServerRequestInterface && ($event->getConfiguration()['table'] ?? '') === 'tt_content') {
            $event->setRecords($this->filter($event->getRecords(), $request));
        }
    }

    #[AsEventListener('webcon-newsletter/demo-notice-cache')]
    public function cachePerTransport(BeforePageCacheIdentifierIsHashedEvent $event): void
    {
        $site = $event->getRequest()->getAttribute('site');
        $page = $event->getRequest()->getAttribute('frontend.page.information');
        if ($site instanceof Site && $page instanceof PageInformation
            && $this->statusPageResolver->statusOf($site, $page->getId(), Cast::string($page->getPageRecord()['slug'] ?? '')) === StatusPage::Pending
        ) {
            $event->setPageCacheIdentifierParameters([
                ...$event->getPageCacheIdentifierParameters(),
                'newsletterDryRun' => !$this->transportFactory->decide($site)->isLive(),
            ]);
        }
    }

    /**
     * @param array<array-key, mixed> $records
     *
     * @return array<array-key, mixed>
     */
    private function filter(array $records, ServerRequestInterface $request): array
    {
        $kept = array_filter($records, static fn(mixed $record): bool => !self::isDemo($record));
        $site = $request->getAttribute('site');

        // The transport is asked only where there is something to hide.
        return count($kept) === count($records) || !$site instanceof Site || !$this->transportFactory->decide($site)->isLive()
            ? $records
            : array_values($kept);
    }

    private static function isDemo(mixed $record): bool
    {
        $row = match (true) {
            $record instanceof RecordInterface => $record->getRawRecord()?->toArray() ?? [],
            is_array($record) => $record,
            default => [],
        };

        return array_any($row, static fn(mixed $value): bool => is_string($value) && str_contains($value, self::QUERY));
    }
}
