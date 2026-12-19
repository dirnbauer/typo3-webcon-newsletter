<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Configuration;

use Webconsulting\WebconNewsletter\Domain\Enum\SecretSource;

/** Where a key was found, and the key. "problem" is set when the vault has it but refused it. */
final readonly class ResolvedSecret
{
    /**
     * @param string $problem short reason for the log, without the value: "AccessDeniedException"
     */
    public function __construct(
        public SecretSource $source,
        public ?Secret $secret = null,
        public string $problem = '',
    ) {}

    public function isFound(): bool
    {
        return $this->secret !== null;
    }
}
