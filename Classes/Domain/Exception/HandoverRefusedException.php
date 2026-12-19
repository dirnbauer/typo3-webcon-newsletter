<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Exception;

use Webconsulting\WebconNewsletter\Domain\Dto\PreflightReport;

/** The issue may not be approved or handed over now. Nothing was sent. */
final class HandoverRefusedException extends NewsletterException
{
    /**
     * @param array<string|int, string|int> $arguments
     * @param PreflightReport|null $report set when blocking checks are the reason
     */
    public function __construct(
        string $message,
        string $label,
        array $arguments = [],
        public readonly ?PreflightReport $report = null,
    ) {
        parent::__construct($message, 1766180105, $label, $arguments);
    }
}
