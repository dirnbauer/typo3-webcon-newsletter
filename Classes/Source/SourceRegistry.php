<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Source;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Contract\ContentSourceInterface;

/** Every content source of the installation. Implementing the interface is all a source has to do. */
readonly class SourceRegistry
{
    /**
     * @param iterable<ContentSourceInterface> $sources
     */
    public function __construct(
        #[AutowireIterator('webcon_newsletter.content_source')]
        private iterable $sources,
    ) {}

    /**
     * @return list<ContentSourceInterface>
     */
    public function forSite(Site $site): array
    {
        $available = [];
        foreach ($this->sources as $source) {
            if ($source->isAvailable($site)) {
                $available[$source->getIdentifier()] ??= $source;
            }
        }

        return array_values($available);
    }

    public function get(Site $site, string $identifier): ?ContentSourceInterface
    {
        return array_find($this->forSite($site), static fn(ContentSourceInterface $source): bool => $source->getIdentifier() === $identifier);
    }
}
