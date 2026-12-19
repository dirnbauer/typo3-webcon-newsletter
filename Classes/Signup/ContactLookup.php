<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Contract\NewsletterTransportInterface;
use Webconsulting\WebconNewsletter\Contract\TransportFactoryInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\ContactInfo;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportErrorKind;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportReason;
use Webconsulting\WebconNewsletter\Domain\Exception\TransportException;
use Webconsulting\WebconNewsletter\Support\Cast;

/** Asks Brevo about one address. A profile page may use an answer of the last five minutes. */
readonly class ContactLookup
{
    private const int LIFETIME = 300;

    public function __construct(
        private TransportFactoryInterface $transportFactory,
        private TokenService $tokenService,
        #[Autowire(service: 'cache.webcon_newsletter')]
        private FrontendInterface $cache,
    ) {}

    /** @throws TransportException */
    public function cached(Site $site, #[\SensitiveParameter] string $email): ?ContactInfo
    {
        $entry = $this->cache->get($this->key($site, $email));
        if (is_array($entry)) {
            return ($entry['known'] ?? false) === true
                ? new ContactInfo(Cast::uids($entry['lists'] ?? []), ($entry['blocked'] ?? false) === true, Cast::uids($entry['unsubscribed'] ?? []))
                : null;
        }

        return $this->fresh($site, $email);
    }

    /** @throws TransportException */
    public function fresh(Site $site, #[\SensitiveParameter] string $email): ?ContactInfo
    {
        $transport = $this->transport($site);
        $contact = $transport->contact($email);
        // The dry run reads its own tables, which are always up to date.
        if ($transport->isLive()) {
            $this->cache->set($this->key($site, $email), [
                'known' => $contact !== null,
                'lists' => $contact->listIds ?? [],
                'blocked' => $contact->blocked ?? false,
                'unsubscribed' => $contact->unsubscribedListIds ?? [],
            ], [], self::LIFETIME);
        }

        return $contact;
    }

    /**
     * The transport of a site. Without its key the factory falls back to the dry run, which would
     * call a request sent that nobody has sent.
     *
     * @throws TransportException
     */
    public function transport(Site $site): NewsletterTransportInterface
    {
        if ($this->transportFactory->decide($site)->reason === TransportReason::KeyMissing) {
            throw new TransportException(TransportErrorKind::KeyRefused, 'sign-up', brevoMessage: 'No API key was found.');
        }

        return $this->transportFactory->forSite($site);
    }

    public function forget(Site $site, #[\SensitiveParameter] string $email): void
    {
        $this->cache->remove($this->key($site, $email));
    }

    private function key(Site $site, #[\SensitiveParameter] string $email): string
    {
        return 'contact-' . $this->tokenService->pseudonym($site->getIdentifier(), $email);
    }
}
