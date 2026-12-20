<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit\Transport;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;
use TYPO3\CMS\Core\Cache\Backend\TransientMemoryBackend;
use TYPO3\CMS\Core\Cache\Frontend\VariableFrontend;
use Webconsulting\WebconNewsletter\Configuration\Secret;
use Webconsulting\WebconNewsletter\Tests\Support\ScriptedRequestFactory;
use Webconsulting\WebconNewsletter\Transport\BrevoProof;
use Webconsulting\WebconNewsletter\Transport\ProofImagePublisher;

final class BrevoProofTest extends TestCase
{
    private const string ORIGIN = 'https://public.example';
    private const string ADDRESS = 'proof@example.org';
    private const string BASE = '/fileadmin/newsletter/proofs/';

    private function send(ScriptedRequestFactory $http, ProofImagePublisher $publisher, bool $additional = false): string
    {
        $service = new BrevoProof($http, new VariableFrontend('test', new TransientMemoryBackend()), $publisher);
        $part = (new DataPart('public crop', 'photo.jpg', 'image/jpeg'))->asInline();
        $mail = (new Email())->subject('[Test 1] News')->text('News')->addPart($part);
        $html = '<img src="cid:' . $part->getContentId() . '">';
        if ($additional) {
            // Different content IDs, identical bytes. An unused logo must stay local.
            foreach (['new crop', 'new crop', 'unused'] as $bytes) {
                $image = (new DataPart($bytes, 'logo.png', 'image/png'))->asInline();
                $mail->addPart($image);
                if ($bytes !== 'unused') {
                    $html .= '<img src="cid:' . $image->getContentId() . '">';
                }
            }
        }

        return $service->sendWithStatus($mail->html($html), self::ADDRESS, self::ORIGIN, 'demo', new Secret('test-key'));
    }

    #[Test]
    public function checksThePublicCropWithoutSendingCredentialsToTheImageServer(): void
    {
        $http = (new ScriptedRequestFactory())->bytes('public crop')->answer(201, ['messageId' => 'proof-id']);
        $publisher = $this->createMock(ProofImagePublisher::class);
        $publisher->expects(self::never())->method('publish');
        self::assertSame('sent', $this->send($http, $publisher));
        $path = self::BASE . hash('sha256', 'public crop') . '.jpg';
        self::assertSame(['GET ' . $path, 'POST /v3/smtp/email'], $http->calls());
        $image = $http->requests[0];
        $send = $http->requests[1];
        self::assertNotNull($image);
        self::assertNotNull($send);
        self::assertArrayNotHasKey('headers', $image['options']);
        self::assertFalse($image['options']['allow_redirects']);
        $body = $send['body'];
        self::assertIsArray($body);
        self::assertSame('<img src="' . self::ORIGIN . $path . '">', $body['htmlContent']);
        self::assertSame([['email' => self::ADDRESS]], $body['to']);
    }

    #[Test]
    public function publishesOnlyMissingCropsOnceAndChecksTheResultBeforeSending(): void
    {
        $http = (new ScriptedRequestFactory())->bytes('public crop')->answer(404)->bytes('new crop')->answer(201, ['messageId' => 'ok']);
        $name = hash('sha256', 'new crop') . '.png';
        $publisher = $this->createMock(ProofImagePublisher::class);
        $publisher->expects(self::once())->method('publish')->with([$name => 'new crop'])->willReturn(true);
        self::assertSame('sent', $this->send($http, $publisher, true));
        self::assertSame([
            'GET ' . self::BASE . hash('sha256', 'public crop') . '.jpg',
            'GET ' . self::BASE . $name,
            'GET ' . self::BASE . $name,
            'POST /v3/smtp/email',
        ], $http->calls());
        $html = $http->requests[3]['body']['htmlContent'] ?? '';
        self::assertIsString($html);
        self::assertSame(2, substr_count($html, self::ORIGIN . self::BASE . $name));
        self::assertStringNotContainsString('cid:', $html);
    }

    #[Test]
    public function aChangedImageOrServerErrorNeverTriggersAnOverwriteOrSend(): void
    {
        $publisher = $this->createMock(ProofImagePublisher::class);
        $publisher->expects(self::never())->method('publish');
        foreach ([(new ScriptedRequestFactory())->bytes('wrong crop'), (new ScriptedRequestFactory())->answer(503),
            (new ScriptedRequestFactory())->answer(302), (new ScriptedRequestFactory())->failWith('timeout')] as $http) {
            self::assertSame('images', $this->send($http, $publisher));
            self::assertCount(1, $http->requests);
        }
    }

    #[Test]
    public function publishedBytesMustBeReadableAndMatch(): void
    {
        $publisher = $this->createMock(ProofImagePublisher::class);
        $publisher->expects(self::exactly(3))->method('publish')->willReturn(false, true, true);
        foreach ([(new ScriptedRequestFactory())->answer(404), (new ScriptedRequestFactory())->answer(404)->answer(404),
            (new ScriptedRequestFactory())->answer(404)->bytes('wrong crop')] as $index => $http) {
            self::assertSame('images', $this->send($http, $publisher));
            self::assertCount($index === 0 ? 1 : 2, $http->requests);
        }
    }
}
