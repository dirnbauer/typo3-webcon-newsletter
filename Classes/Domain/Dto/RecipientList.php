<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

final readonly class RecipientList
{
    public function __construct(
        public int $id,
        public string $name,
        public int $folderId,
        /** Brevo's "uniqueSubscribers". */
        public int $contacts,
    ) {}
}
