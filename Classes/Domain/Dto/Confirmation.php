<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

use Webconsulting\WebconNewsletter\Domain\Enum\StatusPage;

/** Where a person goes who opened the link of the confirmation mail. */
final readonly class Confirmation
{
    /**
     * @param int|null $languageId language of the request, null when the token tells nothing
     */
    public function __construct(
        public StatusPage $statusPage,
        public ?int $languageId = null,
    ) {}
}
