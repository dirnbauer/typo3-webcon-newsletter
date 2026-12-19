<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Exception;

use Webconsulting\WebconNewsletter\Domain\Enum\IssueState;

final class InvalidTransitionException extends NewsletterException
{
    public static function between(IssueState $from, IssueState $to): self
    {
        return new self(
            sprintf('An issue cannot go from "%s" to "%s".', $from->value, $to->value),
            1766180101,
            'webcon_newsletter.domain:error.invalidTransition',
        );
    }
}
