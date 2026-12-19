<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight\Check;

use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\FixTarget;

/** Gmail clips a mail above some 102 KB, and the clipped part is the footer with the unsubscribe link. */
readonly class SizeCheck extends AbstractCheck
{
    public const int WARNING = 80 * 1024;
    public const int BLOCKING = 100 * 1024;

    public function getIdentifier(): string
    {
        return 'size';
    }

    public function getPosition(): int
    {
        return 100;
    }

    public function check(PreflightContext $context): PreflightResult
    {
        $bytes = $context->email->bytes();
        $arguments = ['size' => (int)ceil($bytes / 1024), 'limit' => intdiv(self::BLOCKING, 1024)];

        return match (true) {
            $bytes >= self::BLOCKING => $this->blocked('size.blocking', FixTarget::StepContent, $arguments),
            $bytes >= self::WARNING => $this->warned('size.warning', FixTarget::StepContent, $arguments),
            default => $this->passed('size.passed', $arguments),
        };
    }
}
