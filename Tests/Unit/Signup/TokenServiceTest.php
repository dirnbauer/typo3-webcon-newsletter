<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit\Signup;

use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Crypto\HashService;
use Webconsulting\WebconNewsletter\Domain\Model\ConsentRecord;
use Webconsulting\WebconNewsletter\Signup\TokenService;

#[BackupGlobals(true)]
final class TokenServiceTest extends TestCase
{
    private TokenService $subject;

    protected function setUp(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = 'webcon-newsletter-unit-tests';
        $this->subject = new TokenService(new HashService());
    }

    #[Test]
    public function aTokenLeadsBackToItsRecordAndHoldsNoAddress(): void
    {
        $token = $this->token();

        self::assertSame(42, $this->subject->recordUid($token, 'main'));
        self::assertStringNotContainsString('person', $token);
        self::assertSame($token, rawurlencode($token));
    }

    #[Test]
    public function aChangedTokenIsRefused(): void
    {
        $token = $this->token();

        self::assertNull($this->subject->recordUid('43' . substr($token, 2), 'main'));
        self::assertNull($this->subject->recordUid(substr($token, 0, -1) . (str_ends_with($token, '0') ? '1' : '0'), 'main'));
        self::assertNull($this->subject->recordUid($token, 'other'));
        self::assertNull($this->subject->recordUid($token . "\n", 'main'));
        self::assertNull($this->subject->recordUid('', 'main'));
    }

    private function token(): string
    {
        return $this->subject->create(ConsentRecord::fromRow(['uid' => 42, 'site_identifier' => 'main', 'email' => 'person@example.org', 'requested_at' => 1800000000]));
    }
}
