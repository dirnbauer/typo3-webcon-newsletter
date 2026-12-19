<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Transport;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use Webconsulting\WebconNewsletter\Contract\AccountDirectoryInterface;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportErrorKind;
use Webconsulting\WebconNewsletter\Support\Cast;
use Webconsulting\WebconNewsletter\Tests\Functional\Handover\HandoverTestCase;

final class AccountDirectoryTest extends HandoverTestCase
{
    private AccountDirectoryInterface $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connectBrevo();
        $this->directory = $this->get(AccountDirectoryInterface::class);
    }

    #[Test]
    public function anAnswerIsKeptForTenMinutesAndReloadedOnRequest(): void
    {
        $this->http()->answer(200, ['senders' => [['id' => 1, 'email' => 'a@example.org', 'active' => true]]])->answer(200, ['senders' => []]);

        self::assertCount(1, $this->directory->senders($this->site())->value ?? []);
        $second = $this->directory->senders($this->site());
        self::assertSame('a@example.org', ($second->value ?? [])[0]?->email);
        self::assertNull($second->error);
        self::assertCount(1, $this->http()->requests);
        self::assertSame([], $this->directory->senders($this->site(), true)->value);
        self::assertCount(2, $this->http()->requests);
        $this->assertNoKeyStored();
    }

    #[Test]
    public function anOldAnswerIsShownWithTheErrorAndTheErrorIsNotRepeatedAtOnce(): void
    {
        $this->http()->answer(200, ['senders' => [['id' => 1, 'email' => 'a@example.org']]])->failWith('timed out')->answer(200, ['senders' => []]);
        $this->directory->senders($this->site());
        $this->age(601);

        $read = $this->directory->senders($this->site());
        self::assertSame('a@example.org', ($read->value ?? [])[0]?->email);
        self::assertSame(TransportErrorKind::Timeout, $read->error?->kind);
        self::assertEqualsWithDelta(time() - 601, $read->readAt?->getTimestamp(), 2);
        self::assertSame(TransportErrorKind::Timeout, $this->directory->senders($this->site())->error?->kind);
        self::assertCount(2, $this->http()->requests);
        self::assertNull($this->directory->senders($this->site(), true)->error);
    }

    #[Test]
    public function belowTenRemainingCallsOnlyAnEditorReads(): void
    {
        $headers = ['x-sib-ratelimit-remaining' => '9', 'x-sib-ratelimit-reset' => '1200'];
        $this->http()->answer(200, ['senders' => []], $headers)->answer(200, ['segments' => []], ['x-sib-ratelimit-remaining' => '0', 'x-sib-ratelimit-reset' => '1200']);
        $this->directory->senders($this->site());

        $held = $this->directory->segments($this->site());
        self::assertSame(TransportErrorKind::RateLimited, $held->error?->kind);
        self::assertGreaterThan(1190, $held->retryAfter);
        self::assertNull($this->directory->segments($this->site(), true)->error);
        self::assertSame(TransportErrorKind::RateLimited, $this->directory->account($this->site(), true)->error?->kind);
        self::assertCount(2, $this->http()->requests);
    }

    #[Test]
    public function forgettingASiteAsksAgain(): void
    {
        $this->http()->answer(200, ['senders' => []])->answer(200, ['senders' => []]);
        $this->directory->senders($this->site());
        $this->directory->forget($this->site());
        $this->directory->senders($this->site());

        self::assertCount(2, $this->http()->requests);
    }

    private function age(int $seconds): void
    {
        $cache = $this->get(CacheManager::class)->getCache('webcon_newsletter');
        $key = 'senders-' . sha1('test');
        $entry = Cast::map($cache->get($key));
        $cache->set($key, [...$entry, 'readAt' => time() - $seconds], [sha1('test')]);
    }
}
