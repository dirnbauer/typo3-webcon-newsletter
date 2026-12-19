<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Exception;

use Webconsulting\WebconNewsletter\Domain\Enum\IssueState;

/** The issue is on its way to Brevo, scheduled or sent: its content is closed. */
final class NotEditableException extends NewsletterException
{
    public static function inState(int $uid, IssueState $state): self
    {
        return new self(
            sprintf('Issue %d cannot be changed in the state "%s".', $uid, $state->value),
            1766180103,
            'webcon_newsletter.domain:error.notEditable',
        );
    }
}
