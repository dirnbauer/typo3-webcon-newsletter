<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Transport;

use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Mail\MailerInterface;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Configuration\MasterDataFactory;
use Webconsulting\WebconNewsletter\Configuration\SecretResolver;
use Webconsulting\WebconNewsletter\Contract\NewsletterTransportInterface;
use Webconsulting\WebconNewsletter\Contract\TransportFactoryInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\TransportDecision;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportName;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportReason;
use Webconsulting\WebconNewsletter\Support\Cast;
use Webconsulting\WebconNewsletter\Transport\Brevo\BrevoClient;
use Webconsulting\WebconNewsletter\Transport\Brevo\BrevoTransport;
use Webconsulting\WebconNewsletter\Transport\Brevo\RateLimit;

#[AsAlias(TransportFactoryInterface::class)]
readonly class TransportFactory implements TransportFactoryInterface
{
    public const string LOCK = 'WEBCON_NEWSLETTER_FORCE_DRYRUN';

    public function __construct(
        private MasterDataFactory $masterDataFactory,
        private SecretResolver $secretResolver,
        private ConnectionPool $connectionPool,
        private Registry $registry,
        private MailerInterface $mailer,
        private RequestFactory $requestFactory,
        #[Autowire(service: 'cache.webcon_newsletter')]
        private FrontendInterface $cache,
    ) {}

    public function forSite(Site $site): NewsletterTransportInterface
    {
        if ($this->decide($site)->isLive()) {
            $secret = $this->secretResolver->brevo($this->masterDataFactory->forSite($site))->secret;
            if ($secret !== null) {
                return new BrevoTransport(new BrevoClient($this->requestFactory, $secret, new RateLimit($this->cache, $site->getIdentifier())));
            }
        }

        return $this->dryRun($site);
    }

    public function dryRun(Site $site): NewsletterTransportInterface
    {
        return new DryRunTransport($site->getIdentifier(), $this->connectionPool, $this->registry, $this->mailer);
    }

    public function decide(Site $site): TransportDecision
    {
        if (self::isLocked()) {
            return new TransportDecision(TransportName::DryRun, TransportReason::Locked);
        }
        $masterData = $this->masterDataFactory->forSite($site);
        if ($masterData->transport !== TransportName::Brevo) {
            return new TransportDecision(TransportName::DryRun, TransportReason::Configured);
        }

        return $this->secretResolver->brevo($masterData)->isFound()
            ? new TransportDecision(TransportName::Brevo, TransportReason::Live)
            : new TransportDecision(TransportName::DryRun, TransportReason::KeyMissing);
    }

    /** Either place is enough: a web server may hand the variable over in one and not in the other. */
    public static function isLocked(): bool
    {
        foreach ([$_ENV[self::LOCK] ?? null, $_SERVER[self::LOCK] ?? null, getenv(self::LOCK)] as $value) {
            if ($value !== null && $value !== false && Cast::bool($value)) {
                return true;
            }
        }

        return false;
    }
}
