<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

final readonly class SendingDomain
{
    public function __construct(
        public int $id,
        public string $name,
        public bool $authenticated,
        public bool $verified,
    ) {}
}
