<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Support;

use Psr\Log\AbstractLogger;

/** Keeps what was logged, to look for secrets in it. */
final class CollectingLogger extends AbstractLogger
{
    private string $lines = '';

    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->lines .= (is_string($level) ? $level : '') . ' ' . $message . ' ' . json_encode($context) . "\n";
    }

    public function lines(): string
    {
        return $this->lines;
    }
}
