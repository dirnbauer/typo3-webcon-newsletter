<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Transport;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Locking\LockFactory;
use Webconsulting\WebconNewsletter\Backend\Access;
use Webconsulting\WebconNewsletter\Configuration\Secret;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Email\EmailDocumentFactory;
use Webconsulting\WebconNewsletter\Email\EmailRenderer;

/** Opt-in developer self-test. Never a campaign transport or a replacement for the Brevo test. */
class SingleTestMail
{
    public function __construct(
        private readonly Access $access,
        private readonly BrevoProof $brevo,
        private readonly EmailDocumentFactory $documents,
        private readonly EmailRenderer $renderer,
        private readonly LockFactory $locks,
        #[Autowire(service: 'cache.webcon_newsletter')]
        private readonly FrontendInterface $cache,
    ) {}

    public function provider(): string
    {
        return getenv('WEBCON_NEWSLETTER_PROOF_SITE') !== false ? 'Brevo' : 'Gmail';
    }

    private function origin(): string
    {
        return (string)getenv($this->provider() === 'Brevo' ? 'WEBCON_NEWSLETTER_PROOF_ORIGIN' : 'WEBCON_NEWSLETTER_GMAIL_ORIGIN');
    }

    public function address(Issue $issue): string
    {
        $brevo = $this->provider() === 'Brevo';
        $address = (string)getenv($brevo ? 'WEBCON_NEWSLETTER_PROOF_USER' : 'WEBCON_NEWSLETTER_GMAIL_USER');
        if (!Environment::getContext()->isDevelopment() || TransportFactory::isLocked()
            || !$this->access->isLive() || !$this->access->user()?->isAdmin()
            || !$issue->state->isEditable() || $issue->siteIdentifier === ''
            || $issue->siteIdentifier !== getenv($brevo ? 'WEBCON_NEWSLETTER_PROOF_SITE' : 'WEBCON_NEWSLETTER_GMAIL_SITE')
            || !filter_var($address, FILTER_VALIDATE_EMAIL)
            || !preg_match('~^https://[a-z0-9.-]+$~iD', $this->origin())
        ) {
            return '';
        }

        return $address;
    }

    public function ready(): bool
    {
        return $this->password() !== '';
    }

    private function password(): string
    {
        $path = (string)getenv($this->provider() === 'Brevo' ? 'WEBCON_NEWSLETTER_PROOF_KEY_FILE' : 'WEBCON_NEWSLETTER_GMAIL_PASSWORD_FILE');
        if (!str_starts_with($path, '/') || !is_file($path) || !is_readable($path)) {
            return '';
        }
        $value = trim((string)file_get_contents($path, false, null, 0, 512));
        if ($this->provider() === 'Brevo') {
            return preg_match('/^xkeysib-[a-zA-Z0-9_-]+$/D', $value) ? $value : '';
        }
        $password = str_replace(' ', '', $value);

        return preg_match('/^[a-zA-Z0-9]{16}$/D', $password) ? $password : '';
    }

    /** @return 'sent'|'wait'|'images'|'failed' */
    public function send(Issue $issue): string
    {
        $address = $this->address($issue);
        if ($address === '' || ($password = $this->password()) === '') {
            return 'failed';
        }

        $key = 'proof_' . hash('sha256', $issue->siteIdentifier);
        $lock = $this->locks->createLocker($key);
        if (!$lock->acquire()) {
            return 'wait';
        }
        try {
            if ($this->cache->has($key)) {
                return 'wait';
            }
            $mail = $this->renderer->testMessage($this->documents->forIssue($issue), $this->origin());
            $this->cache->set($key, true, [], 60);
            if ($this->provider() === 'Brevo') {
                $status = $this->brevo->sendWithStatus($mail, $address, $this->origin(), $issue->siteIdentifier, new Secret($password));
                if ($status === 'images') {
                    // Safe to retry immediately. The message has not reached Brevo.
                    $this->cache->remove($key);
                }

                return $status;
            }
            $account = new Address($address);
            $this->deliver($mail->from($account)->to($account), new Envelope($account, [$account]), $password);

            return 'sent';
        } catch (\Throwable) {
            // Provider diagnostics and credentials must never reach the wizard or its logs.
            return 'failed';
        } finally {
            $lock->release();
        }
    }

    protected function deliver(Email $mail, Envelope $envelope, #[\SensitiveParameter] string $password): void
    {
        $smtp = new EsmtpTransport('smtp.gmail.com', 465, true);
        $smtp->setUsername($envelope->getSender()->getAddress());
        $smtp->setPassword($password);
        $smtp->send($mail, $envelope);
    }
}
