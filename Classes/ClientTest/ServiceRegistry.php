<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\ClientTest;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Configuration\MasterDataFactory;
use Webconsulting\WebconNewsletter\Contract\ClientTestServiceInterface;
use Webconsulting\WebconNewsletter\Contract\TransportFactoryInterface;

/** Which testing service a site uses. In the dry run it is always the fixture. */
readonly class ServiceRegistry
{
    /**
     * @param iterable<ClientTestServiceInterface> $services
     */
    public function __construct(
        #[AutowireIterator('webcon_newsletter.client_test')]
        private iterable $services,
        private TransportFactoryInterface $transportFactory,
        private MasterDataFactory $masterDataFactory,
    ) {}

    /**
     * The services an integrator can choose in the master data.
     *
     * @return array<string, ClientTestServiceInterface>
     */
    public function selectable(): array
    {
        $services = [];
        foreach ($this->services as $service) {
            if ($service->getIdentifier() !== FixtureService::IDENTIFIER) {
                $services[$service->getIdentifier()] = $service;
            }
        }

        return $services;
    }

    public function get(string $identifier): ?ClientTestServiceInterface
    {
        foreach ($this->services as $service) {
            if ($service->getIdentifier() === $identifier) {
                return $service;
            }
        }

        return null;
    }

    /** The service that takes an issue now, or null when none is chosen or something is missing. */
    public function forSite(Site $site): ?ClientTestServiceInterface
    {
        if (!$this->transportFactory->decide($site)->isLive()) {
            return $this->get(FixtureService::IDENTIFIER);
        }
        $service = $this->selectable()[$this->masterDataFactory->forSite($site)->clientTest->service] ?? null;

        return $service !== null && $service->isAvailable($site) ? $service : null;
    }
}
