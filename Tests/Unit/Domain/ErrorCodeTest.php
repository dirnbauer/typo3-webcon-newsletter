<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use Webconsulting\WebconNewsletter\Domain\Enum\ErrorClass;
use Webconsulting\WebconNewsletter\Domain\Enum\StatusPage;
use Webconsulting\WebconNewsletter\Domain\ErrorCode;

final class ErrorCodeTest extends TestCase
{
    /**
     * @return iterable<string, array{string, ErrorClass, bool, string|null, StatusPage|null}>
     */
    public static function codes(): iterable
    {
        foreach (['NL-1001', 'NL-1002'] as $code) {
            yield $code => [$code, ErrorClass::InputInvalid, false, null, null];
        }
        yield 'NL-2001' => ['NL-2001', ErrorClass::ConsentMissing, false, null, null];
        foreach (['NL-3001', 'NL-3002', 'NL-3003', 'NL-3004'] as $code) {
            yield $code => [$code, ErrorClass::Temporary, true, LogLevel::WARNING, StatusPage::Pending];
        }
        yield 'NL-3005' => ['NL-3005', ErrorClass::Temporary, false, LogLevel::WARNING, StatusPage::Pending];
        foreach (['NL-4001', 'NL-4002'] as $code) {
            yield $code => [$code, ErrorClass::Blocked, false, LogLevel::NOTICE, StatusPage::Pending];
        }
        foreach (['NL-5001', 'NL-5002', 'NL-5003', 'NL-5004', 'NL-5005', 'NL-5006'] as $code) {
            yield $code => [$code, ErrorClass::Configuration, false, LogLevel::ERROR, StatusPage::Error];
        }
    }

    #[Test]
    #[DataProvider('codes')]
    public function everyCodeHasItsClassRetryRuleLogLevelAndPage(string $value, ErrorClass $class, bool $retried, ?string $logLevel, ?StatusPage $page): void
    {
        $code = ErrorCode::from($value);

        self::assertSame($class, $code->errorClass());
        self::assertSame($retried, $code->isRetried());
        self::assertSame($logLevel, $code->logLevel());
        self::assertSame($page, $code->statusPage());
    }

    #[Test]
    public function thereAreNoOtherCodes(): void
    {
        self::assertSameSize(iterator_to_array(self::codes()), ErrorCode::cases());
        self::assertSame(LogLevel::ERROR, ErrorCode::Timeout->logLevel(true), 'giving up is an error');
    }
}
