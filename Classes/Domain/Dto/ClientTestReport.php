<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

final readonly class ClientTestReport
{
    /**
     * @param string $url the report at the provider, empty when there is none to open
     * @param list<array{client: string, image: string, passed: bool}> $screenshots "image" is an EXT: path or an https URL
     * @param bool $example true for a fixture: the screen marks it as an example
     */
    public function __construct(
        public string $url,
        public array $screenshots = [],
        public bool $example = false,
    ) {}
}
