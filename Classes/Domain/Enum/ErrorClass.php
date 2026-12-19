<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Enum;

/** The five classes of a failed sign-up or withdrawal. */
enum ErrorClass: int
{
    case InputInvalid = 1;
    case ConsentMissing = 2;
    case Temporary = 3;
    case Blocked = 4;
    case Configuration = 5;
}
