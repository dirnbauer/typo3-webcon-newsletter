<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Enum;

/**
 * The states of an issue and the only ways between them. IssueStateMachine enforces this table.
 */
enum IssueState: string
{
    case Draft = 'draft';
    case Approved = 'approved';
    /** The create call is out, no answer stored yet. */
    case HandingOver = 'handing_over';
    /** The call timed out: Brevo may or may not have the campaign. */
    case Unknown = 'unknown';
    case HandedOver = 'handed_over';
    case Scheduled = 'scheduled';
    case Sent = 'sent';
    case Failed = 'failed';

    /**
     * @return list<self>
     */
    public function targets(): array
    {
        return match ($this) {
            self::Draft => [self::Approved],
            self::Approved => [self::Draft, self::HandingOver],
            // Back to "approved": Brevo refused without creating anything (401, 404, 405, 429).
            self::HandingOver => [self::HandedOver, self::Unknown, self::Failed, self::Approved],
            self::Unknown => [self::HandedOver, self::Approved],
            // "failed": Brevo refused the schedule (402). "approved": the campaign is gone (404).
            self::HandedOver => [self::Scheduled, self::Draft, self::Failed, self::Approved],
            self::Scheduled => [self::HandedOver, self::Sent, self::Failed],
            self::Failed => [self::Draft],
            self::Sent => [],
        };
    }

    public function canBecome(self $target): bool
    {
        return in_array($target, $this->targets(), true);
    }

    /** Content, recipients and design may be changed in these states; all but "draft" fall back to it. */
    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Approved, self::HandedOver, self::Failed], true);
    }

    public function label(): string
    {
        return 'webcon_newsletter.domain:state.' . $this->value;
    }
}
