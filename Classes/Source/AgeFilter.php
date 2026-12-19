<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Source;

use Webconsulting\WebconNewsletter\Domain\Dto\SourceQuery;
use Webconsulting\WebconNewsletter\Domain\Enum\AgeDirection;
use Webconsulting\WebconNewsletter\Domain\Enum\SourceMode;

/**
 * "Newer than 30 days", counted in whole days from the issue date: the 30th day before it still
 * belongs to "newer", the 31st is the first that is "older". Records picked one by one have no age.
 */
final class AgeFilter
{
    public static function accepts(SourceQuery $query, \DateTimeImmutable $date): bool
    {
        if ($query->ageDays === null || $query->mode === SourceMode::Fixed) {
            return true;
        }
        $boundary = $query->referenceDate->setTime(0, 0)->modify('-' . $query->ageDays . ' days');

        return $query->direction === AgeDirection::Newer ? $date >= $boundary : $date < $boundary;
    }
}
