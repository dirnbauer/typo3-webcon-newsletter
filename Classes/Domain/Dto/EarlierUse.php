<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

/** The sent issue a record was already part of. */
final readonly class EarlierUse
{
    public function __construct(
        public int $issueUid,
        public string $issueTitle,
        public \DateTimeImmutable $issueDate,
    ) {}
}
