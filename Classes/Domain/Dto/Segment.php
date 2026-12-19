<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

final readonly class Segment
{
    public function __construct(
        public int $id,
        public string $name,
        public string $category,
    ) {}
}
