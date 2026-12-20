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
    ) {}

    public function send(Email $mail, string $address, string $origin, string $site, Secret $key): bool
    {
        $html = $mail->getHtmlBody();
        $text = $mail->getTextBody();
        if (!is_string($html) || !is_string($text)) {
            return false;
        }
        // Brevo's transactional API does not preserve Content-ID. Only use
        // public copies that exactly match the rendered, public FAL crops.
        $images = [];
        foreach ($mail->getAttachments() as $part) {
            $hash = hash('sha256', $part->getBody());
            $url = $origin . '/fileadmin/newsletter/proofs/' . $hash . ($part->getContentType() === 'image/png' ? '.png' : '.jpg');
            if (!in_array($url, $images, true)) {
                $response = $this->http->request($url, 'GET', ['allow_redirects' => false, 'timeout' => 5, 'http_errors' => false]);
                if ($response->getStatusCode() !== 200 || hash('sha256', (string)$response->getBody()) !== $hash) {
                    return false;
                }
            }
            $images['cid:' . $part->getContentId()] = $url;
        }
        $html = strtr($html, $images);
        if (str_contains($html, 'src="cid:')) {
            return false;
        }

        $client = new BrevoClient($this->http, $key, new RateLimit($this->cache, $site));
        $result = $client->request('sendProof', 'POST', '/smtp/email', [
            'sender' => ['email' => $address],
            'to' => [['email' => $address]],
            'subject' => $mail->getSubject(),
            'htmlContent' => $html,
            'textContent' => $text,
        ]);

        return is_string($result['messageId'] ?? null) && $result['messageId'] !== '';
    }
}
