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

final class BrevoProofTest extends TestCase
{
    private const string ORIGIN = 'https://public.example';
    private const string ADDRESS = 'proof@example.org';

    private function send(ScriptedRequestFactory $http): bool
    {
        $service = new BrevoProof($http, new VariableFrontend('test', new TransientMemoryBackend()));
        $part = (new DataPart('public crop', 'photo.jpg', 'image/jpeg'))->asInline();
        $mail = (new Email())->subject('[Test 1] News')->text('News')
            ->html('<img src="cid:' . $part->getContentId() . '">')->addPart($part);

        return $service->send($mail, self::ADDRESS, self::ORIGIN, 'demo', new Secret('test-key'));
    }

    #[Test]
    public function checksThePublicCropWithoutSendingCredentialsToTheImageServer(): void
    {
        $http = (new ScriptedRequestFactory())->bytes('public crop')->answer(201, ['messageId' => 'proof-id']);
        self::assertTrue($this->send($http));
        $path = '/fileadmin/newsletter/proofs/' . hash('sha256', 'public crop') . '.jpg';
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
    public function aMissingOrChangedImageStopsTheSend(): void
    {
        foreach ([(new ScriptedRequestFactory())->answer(404), (new ScriptedRequestFactory())->bytes('different crop')] as $http) {
            self::assertFalse($this->send($http));
            self::assertCount(1, $http->requests);
        }
    }
}
