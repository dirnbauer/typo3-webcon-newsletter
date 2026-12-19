<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

/** The payload of POST /v3/contacts/doubleOptinConfirmation. */
final readonly class DoubleOptInRequest
{
    /**
     * @param list<int> $listIds
     * @param array<string, string|int|float|bool> $attributes
     * @param bool|null $trackingConsent null: the form did not ask
     */
    public function __construct(
        #[\SensitiveParameter]
        public string $email,
        public array $listIds,
        public int $templateId,
        public string $redirectionUrl,
        public array $attributes = [],
        public ?bool $trackingConsent = null,
    ) {}
}
