<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Exception;

/** Somebody else changed the issue since it was read. Nothing was written. */
final class ConcurrentChangeException extends NewsletterException
{
    public static function forIssue(int $uid): self
    {
        return new self(
            sprintf('Issue %d was changed by somebody else in the meantime.', $uid),
            1766180102,
            'webcon_newsletter.domain:error.concurrentChange',
        );
    }
}
