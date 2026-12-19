<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Exception;

/**
 * An error an editor can read. The message is for logs, "label" and "arguments" for the screen.
 */
class NewsletterException extends \RuntimeException
{
    /**
     * @param string $label label reference, such as "webcon_newsletter.domain:error.concurrentChange"
     * @param array<string|int, string|int> $arguments ICU arguments of the label
     */
    public function __construct(
        string $message,
        int $code,
        private readonly string $label,
        private readonly array $arguments = [],
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    public function label(): string
    {
        return $this->label;
    }

    /**
     * @return array<string|int, string|int>
     */
    public function arguments(): array
    {
        return $this->arguments;
    }
}
