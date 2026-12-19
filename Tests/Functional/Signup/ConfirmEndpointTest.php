<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Signup;

use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use Webconsulting\WebconNewsletter\Domain\Dto\WithdrawalRequest;
use Webconsulting\WebconNewsletter\Domain\Enum\ConsentState;
use Webconsulting\WebconNewsletter\Domain\Enum\DeliveryState;
use Webconsulting\WebconNewsletter\Domain\Enum\WithdrawalSource;
use Webconsulting\WebconNewsletter\Middleware\ConfirmEndpoint;

final class ConfirmEndpointTest extends SignupTestCase
{
    private const string BUILT_IN = 'https://newsletter.example/_newsletter/status/';

    #[Test]
    public function theFirstArrivalConfirmsAndTheSecondSaysAlready(): void
    {
        $uid = $this->requested();
        $token = $this->token($uid);
        $this->brevoKnows([7]);

        $first = $this->open($token);
        $second = $this->open($token);

        self::assertSame([303, self::BUILT_IN . 'confirmed'], [$first->getStatusCode(), $first->getHeaderLine('Location')]);
        self::assertSame([303, self::BUILT_IN . 'already'], [$second->getStatusCode(), $second->getHeaderLine('Location')]);
        $record = $this->record($uid);
        self::assertSame(ConsentState::Confirmed, $record->state);
        self::assertNotNull($record->confirmedAt);
        self::assertNotNull($record->verifiedAt);
        foreach ([$first, $second] as $response) {
            self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
            self::assertSame('no-referrer', $response->getHeaderLine('Referrer-Policy'));
            self::assertSame('noindex', $response->getHeaderLine('X-Robots-Tag'));
            self::assertStringNotContainsString($token, $response->getHeaderLine('Location'));
        }
    }

    #[Test]
    public function aWrongOrMissingTokenHasExpired(): void
    {
        $token = $this->token($this->requested());

        foreach (['', 'x', substr($token, 0, -2) . 'zz', str_repeat('9', 5) . substr($token, 1)] as $wrong) {
            self::assertSame(self::BUILT_IN . 'expired', $this->open($wrong)->getHeaderLine('Location'), $wrong);
        }
    }

    #[Test]
    public function theTokenOfAnExpiredRecordHasExpired(): void
    {
        $uid = $this->requested();
        $token = $this->token($uid);
        $this->change($uid, ['state' => 'expired', 'email' => '']);

        self::assertSame(self::BUILT_IN . 'expired', $this->open($token)->getHeaderLine('Location'));
        self::assertSame(ConsentState::Expired, $this->record($uid)->state);
    }

    #[Test]
    public function thePersonReturnsInTheLanguageOfTheRequest(): void
    {
        $token = $this->token($this->requested(1));
        $this->brevoKnows([7]);

        self::assertSame('https://newsletter.example/de/_newsletter/status/confirmed', $this->open($token)->getHeaderLine('Location'));
    }

    #[Test]
    public function aContactThatBrevoDoesNotShowYetIsAskedForAgain(): void
    {
        $uid = $this->requested();
        $this->http()->answer(503);

        self::assertSame(self::BUILT_IN . 'confirmed', $this->open($this->token($uid))->getHeaderLine('Location'));

        self::assertNull($this->record($uid)->verifiedAt);
        $this->change($uid, ['next_attempt_at' => time() - 1]);
        $this->brevoKnows([7]);
        $this->retry();
        self::assertNotNull($this->record($uid)->verifiedAt);
    }

    #[Test]
    public function aLinkOpenedAfterTheWithdrawalDoesNotSubscribe(): void
    {
        $uid = $this->requested();
        $token = $this->token($uid);
        $this->brevoKnowsNobody();
        $this->service()->withdraw(new WithdrawalRequest($this->site(), self::EMAIL, WithdrawalSource::Profile));

        self::assertSame(self::BUILT_IN . 'expired', $this->open($token)->getHeaderLine('Location'));

        self::assertSame([ConsentState::Withdrawn, DeliveryState::Queued], [$this->record($uid)->state, $this->record($uid)->delivery]);
        $this->brevoKnows([7]);
        $this->http()->answer(201);
        $this->retry();
        self::assertSame('POST /v3/contacts/lists/7/contacts/remove', array_slice($this->http()->calls(), -1)[0]);
    }

    #[Test]
    public function aHeadRequestConfirmsNothing(): void
    {
        $uid = $this->requested();

        $response = $this->send('_newsletter/confirm', ['t' => $this->token($uid)], 'HEAD');

        self::assertSame(405, $response->getStatusCode());
        self::assertSame(ConsentState::Requested, $this->record($uid)->state);
    }

    #[Test]
    public function theBuiltInAnswersSpeakTheLanguageOfThePage(): void
    {
        $english = $this->executeFrontendSubRequest(new InternalRequest(self::BUILT_IN . 'pending'));
        $german = $this->executeFrontendSubRequest(new InternalRequest('https://newsletter.example/de/_newsletter/status/pending'));

        self::assertStringContainsString('<h1>Please check your inbox</h1>', (string)$english->getBody());
        self::assertStringContainsString('<title>Bitte sehen Sie in Ihr Postfach</title>', (string)$german->getBody());
        self::assertStringContainsString('<html lang="de', (string)$german->getBody());
        self::assertStringNotContainsString('newsletter-demo=1', (string)$english->getBody());
        self::assertSame('noindex', $english->getHeaderLine('X-Robots-Tag'));

        $this->writeSite(self::DRY_RUN);
        self::assertStringContainsString('newsletter-demo=1', (string)$this->send('_newsletter/status/pending')->getBody());
    }

    #[Test]
    public function inTheDryRunTheWholeWayWorksWithoutARequest(): void
    {
        $this->writeSite(self::DRY_RUN);
        $uid = $this->requestOnly();

        self::assertSame(self::BUILT_IN . 'confirmed', $this->open($this->token($uid))->getHeaderLine('Location'));
        self::assertNotNull($this->record($uid)->verifiedAt);
        $this->service()->withdraw(new WithdrawalRequest($this->site(), self::EMAIL, WithdrawalSource::Profile));
        self::assertSame([], $this->service()->state($this->site(), self::EMAIL)->listIds);
        self::assertSame([], $this->http()->calls());
        // Without a sign-up in this browser, the demo button has nothing to confirm.
        $response = $this->send('_newsletter/confirm', ['newsletter-demo' => '1']);
        self::assertSame(self::BUILT_IN . 'expired', $response->getHeaderLine('Location'));
    }

    private function requested(int $languageId = 0): int
    {
        $this->brevoKnowsNobody();
        $this->http()->answer(201);

        return $this->requestOnly($languageId);
    }

    private function requestOnly(int $languageId = 0): int
    {
        return $this->request(languageId: $languageId)->consentUid;
    }

    private function open(string $token): ResponseInterface
    {
        return $this->send('_newsletter/confirm', ['t' => $token]);
    }

    /**
     * Straight to the middleware: a request through the whole stack gets a container of its own,
     * without the answers of this test.
     *
     * @param array<string, string> $query
     */
    private function send(string $path, array $query = [], string $method = 'GET'): ResponseInterface
    {
        $site = $this->site();
        $request = (new ServerRequest('https://newsletter.example/' . $path, $method))
            ->withQueryParams($query)
            ->withAttribute('site', $site)
            ->withAttribute('language', $site->getDefaultLanguage());

        return $this->get(ConfirmEndpoint::class)->process($request, new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                throw new \LogicException('The endpoint did not answer.', 1766185090);
            }
        });
    }
}
