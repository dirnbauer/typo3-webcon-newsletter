<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Transport;

use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Contract\AccountDirectoryInterface;
use Webconsulting\WebconNewsletter\Contract\NewsletterTransportInterface;
use Webconsulting\WebconNewsletter\Contract\TransportFactoryInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\DirectoryRead;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportErrorKind;
use Webconsulting\WebconNewsletter\Domain\Exception\TransportException;
use Webconsulting\WebconNewsletter\Support\Cast;
use Webconsulting\WebconNewsletter\Transport\Brevo\RateLimit;

/**
 * Keeps what Brevo answered: ten minutes as the current value, a day as the last known one. A failed
 * read is remembered for a minute, so a page with five selects does not wait for five time-outs.
 */
#[AsAlias(AccountDirectoryInterface::class)]
readonly class AccountDirectory implements AccountDirectoryInterface
{
    private const int FRESH = 600;
    private const int KEPT = 86400;
    private const int FAILED = 60;

    public function __construct(
        private TransportFactoryInterface $transportFactory,
        #[Autowire(service: 'cache.webcon_newsletter')]
        private FrontendInterface $cache,
    ) {}

    public function account(Site $site, bool $reload = false): DirectoryRead
    {
        return $this->read($site, 'account', '/account', $reload, static fn(NewsletterTransportInterface $transport) => $transport->account());
    }

    public function senders(Site $site, bool $reload = false): DirectoryRead
    {
        return $this->read($site, 'senders', '/senders', $reload, static fn(NewsletterTransportInterface $transport) => $transport->senders());
    }

    public function domains(Site $site, bool $reload = false): DirectoryRead
    {
        return $this->read($site, 'domains', '/senders/domains', $reload, static fn(NewsletterTransportInterface $transport) => $transport->domains());
    }

    public function lists(Site $site, bool $reload = false): DirectoryRead
    {
        return $this->read($site, 'lists', '/contacts/lists', $reload, static fn(NewsletterTransportInterface $transport) => $transport->lists());
    }

    public function segments(Site $site, bool $reload = false): DirectoryRead
    {
        return $this->read($site, 'segments', '/segments', $reload, static fn(NewsletterTransportInterface $transport) => $transport->segments());
    }

    public function segmentCount(Site $site, int $segmentId, bool $reload = false): DirectoryRead
    {
        return $this->read($site, 'segment-' . $segmentId, '/segments', $reload, static fn(NewsletterTransportInterface $transport) => $transport->segmentCount($segmentId));
    }

    public function folders(Site $site, bool $reload = false): DirectoryRead
    {
        return $this->read($site, 'folders', '/contacts/folders', $reload, static fn(NewsletterTransportInterface $transport) => $transport->folders());
    }

    public function forget(Site $site): void
    {
        $this->cache->flushByTag(self::tag($site));
    }

    /**
     * @template T
     *
     * @param \Closure(NewsletterTransportInterface): T $ask
     *
     * @return DirectoryRead<T>
     */
    private function read(Site $site, string $what, string $path, bool $reload, \Closure $ask): DirectoryRead
    {
        $transport = $this->transportFactory->forSite($site);
        if (!$transport->isLive()) {
            return new DirectoryRead($ask($transport), new \DateTimeImmutable());
        }
        $key = $what . '-' . self::tag($site);
        $entry = Cast::map($this->cache->get($key));
        $readAt = Cast::time($entry['readAt'] ?? 0);
        /** @var T|null $value */
        $value = $entry['value'] ?? null;
        if (!$reload && $readAt !== null && $readAt->getTimestamp() > time() - self::FRESH) {
            return new DirectoryRead($value, $readAt);
        }
        $wait = (new RateLimit($this->cache, $site->getIdentifier()))->wait($path, $reload);
        if ($wait > 0) {
            return new DirectoryRead($value, $readAt, new TransportException(TransportErrorKind::RateLimited, $what, 429, retryAfter: $wait), $wait);
        }
        $failure = $reload ? null : TransportException::fromLog(Cast::map($this->cache->get('failed-' . $key)));
        if ($failure !== null) {
            return new DirectoryRead($value, $readAt, $failure);
        }
        try {
            $value = $ask($transport);
        } catch (TransportException $exception) {
            $this->cache->set('failed-' . $key, $exception->toLog(), [self::tag($site)], self::FAILED);

            return new DirectoryRead($value, $readAt, $exception, $exception->retryAfter);
        }
        $this->cache->set($key, ['value' => $value, 'readAt' => time()], [self::tag($site)], self::KEPT);
        $this->cache->remove('failed-' . $key);

        return new DirectoryRead($value, new \DateTimeImmutable());
    }

    private static function tag(Site $site): string
    {
        return sha1($site->getIdentifier());
    }
}
