<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

final readonly class EmailItem
{
    public function __construct(
        public string $title,
        /** Plain text. */
        public string $text,
        public string $url,
        /** "pages", "news" or the identifier of another source: for a badge. */
        public string $source,
        /** uid in sys_file, 0 when the item shows no image. */
        public int $imageFileUid = 0,
        public ?\DateTimeImmutable $date = null,
        public ?string $aiImageAlt = null,
        public string $fallbackAlt = '',
    ) {}
}
