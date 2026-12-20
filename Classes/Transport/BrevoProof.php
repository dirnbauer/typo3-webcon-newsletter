<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Transport;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mime\Email;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Http\RequestFactory;
use Webconsulting\WebconNewsletter\Configuration\Secret;
use Webconsulting\WebconNewsletter\Transport\Brevo\BrevoClient;
use Webconsulting\WebconNewsletter\Transport\Brevo\RateLimit;

/** A single transactional proof, separate from the campaign API and contact lists. */
final readonly class BrevoProof
{
    public function __construct(
        private RequestFactory $http,
        #[Autowire(service: 'cache.webcon_newsletter')]
        private FrontendInterface $cache,
        private ProofImagePublisher $publisher = new ProofImagePublisher(),
    ) {}

    public function send(Email $mail, string $address, string $origin, string $site, Secret $key): bool
    {
        return $this->sendWithStatus($mail, $address, $origin, $site, $key) === 'sent';
    }

    /** @return 'sent'|'images'|'failed' */
    public function sendWithStatus(Email $mail, string $address, string $origin, string $site, Secret $key): string
    {
        $text = $mail->getTextBody();
        if (!is_string($text)) {
            return 'failed';
        }
        try {
            $html = $this->prepareHtml($mail, $origin);
        } catch (\Throwable) {
            // No provider request has been made yet. Do not expose transport diagnostics.
            return 'images';
        }
        if ($html === null) {
            return 'images';
        }

        $client = new BrevoClient($this->http, $key, new RateLimit($this->cache, $site));
        $result = $client->request('sendProof', 'POST', '/smtp/email', [
            'sender' => ['email' => $address],
            'to' => [['email' => $address]],
            'subject' => $mail->getSubject(),
            'htmlContent' => $html,
            'textContent' => $text,
        ]);

        return is_string($result['messageId'] ?? null) && $result['messageId'] !== '' ? 'sent' : 'failed';
    }

    /** Brevo needs public URLs in place of Content-ID. Never publish a source file or fetch a URL from the HTML. */
    public function prepareHtml(Email $mail, string $origin): ?string
    {
        $html = $mail->getHtmlBody();
        if (!is_string($html)) {
            return null;
        }
        $base = $origin . '/fileadmin/newsletter/proofs/';
        $images = [];
        $crops = [];
        foreach ($mail->getAttachments() as $part) {
            $extension = match ($part->getContentType()) {
                'image/jpeg' => '.jpg',
                'image/png' => '.png',
                default => null,
            };
            $cid = 'cid:' . $part->getContentId();
            if ($extension === null || !str_contains($html, 'src="' . $cid . '"')) {
                continue;
            }
            $bytes = $part->getBody();
            $name = hash('sha256', $bytes) . $extension;
            $images[$cid] = $base . $name;
            $crops[$name] = $bytes;
        }
        $html = strtr($html, $images);
        if (str_contains($html, 'src="cid:')) {
            return null;
        }

        $missing = [];
        foreach ($crops as $name => $bytes) {
            $status = $this->check($base . $name, $bytes);
            if ($status === 404) {
                $missing[$name] = $bytes;
            } elseif ($status !== 200) {
                return null;
            }
        }
        if ($missing !== [] && !$this->publisher->publish($missing)) {
            return null;
        }
        foreach ($missing as $name => $bytes) {
            if ($this->check($base . $name, $bytes) !== 200) {
                return null;
            }
        }

        return $html;
    }

    private function check(string $url, string $bytes): int
    {
        $response = $this->http->request($url, 'GET', ['allow_redirects' => false, 'timeout' => 5, 'http_errors' => false]);
        $status = $response->getStatusCode();

        return $status === 200 && (string)$response->getBody() !== $bytes ? 409 : $status;
    }
}
