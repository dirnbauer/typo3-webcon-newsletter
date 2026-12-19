<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconNewsletter\Domain\Enum\IssueState;

/** The whole table of states: every pair, allowed or not. */
final class IssueStateTest extends TestCase
{
    private const array ALLOWED = [
        'draft' => ['approved'],
        'approved' => ['draft', 'handing_over'],
        'handing_over' => ['handed_over', 'unknown', 'failed', 'approved'],
        'unknown' => ['handed_over', 'approved'],
        'handed_over' => ['scheduled', 'draft', 'failed', 'approved'],
        'scheduled' => ['handed_over', 'sent', 'failed'],
        'sent' => [],
        'failed' => ['draft'],
    ];

    /**
     * @return iterable<string, array{IssueState, IssueState, bool}>
     */
    public static function pairs(): iterable
    {
        foreach (IssueState::cases() as $from) {
            foreach (IssueState::cases() as $to) {
                yield $from->value . ' to ' . $to->value => [$from, $to, in_array($to->value, self::ALLOWED[$from->value], true)];
            }
        }
    }

    #[Test]
    #[DataProvider('pairs')]
    public function exactlyTheTransitionsOfTheTableAreAllowed(IssueState $from, IssueState $to, bool $allowed): void
    {
        self::assertSame($allowed, $from->canBecome($to));
    }
}
