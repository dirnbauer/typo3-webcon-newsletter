<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Email;

use Symfony\Component\DependencyInjection\Attribute\Exclude;
use TYPO3\CMS\Core\Resource\ProcessedFile;

/** An image as the mail shows it: an absolute https URL, the size it is drawn at, and its alt text. */
#[Exclude]
final readonly class EmailImage
{
    public function __construct(
        public string $url,
        public int $width,
        public int $height,
        public string $alt,
        public ?ProcessedFile $file = null,
    ) {}
}
