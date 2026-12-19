<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

final readonly class Sender
{
    public function __construct(
        public int $id,
        public string $name,
        public string $email,
        public bool $active,
    ) {}

    public function domain(): string
    {
        return strtolower(substr((string)strrchr($this->email, '@'), 1));
    }
}
