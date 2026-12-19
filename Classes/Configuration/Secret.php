<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Configuration;

/**
 * A key that does not show itself: not in dumps, logs, exceptions or serialised data.
 */
final readonly class Secret
{
    public function __construct(
        #[\SensitiveParameter]
        private string $value,
    ) {}

    /** The only way to the value. Call it where the request header is written, nowhere else. */
    public function reveal(): string
    {
        return $this->value;
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['value' => '(hidden)'];
    }

    /**
     * @return array<string, string>
     */
    public function __serialize(): array
    {
        throw new \LogicException('A secret cannot be serialised.', 1766180110);
    }
}
