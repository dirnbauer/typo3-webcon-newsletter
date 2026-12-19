<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit\Source;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Domain\Dto\SourceQuery;
use Webconsulting\WebconNewsletter\Domain\Enum\AgeDirection;
use Webconsulting\WebconNewsletter\Domain\Enum\SourceMode;
use Webconsulting\WebconNewsletter\Source\AgeFilter;

final class AgeFilterTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int|null, AgeDirection, bool}>
     */
    public static function dates(): iterable
    {
        yield 'newer, boundary day' => ['2026-12-16 00:00:00', 30, AgeDirection::Newer, true];
        yield 'newer, the day before' => ['2026-12-15 23:59:59', 30, AgeDirection::Newer, false];
        yield 'older, boundary day' => ['2026-12-16 00:00:00', 30, AgeDirection::Older, false];
        yield 'older, the day before' => ['2026-12-15 23:59:59', 30, AgeDirection::Older, true];
        yield 'zero days is the issue date itself' => ['2027-01-15 00:00:00', 0, AgeDirection::Newer, true];
        yield 'no filter' => ['1999-01-01', null, AgeDirection::Newer, true];
    }

    #[Test]
    #[DataProvider('dates')]
    public function bothDirectionsMeetAtTheBoundaryDay(string $date, ?int $days, AgeDirection $direction, bool $accepted): void
    {
        $site = new Site('test', 1, ['base' => 'https://example.org/']);
        $issueDate = new \DateTimeImmutable('2027-01-15 12:00');
        $query = new SourceQuery($site, $site->getDefaultLanguage(), SourceMode::Container, [1], 1, $days, $direction, $issueDate, $issueDate);

        self::assertSame($accepted, AgeFilter::accepts($query, new \DateTimeImmutable($date)));
    }
}
