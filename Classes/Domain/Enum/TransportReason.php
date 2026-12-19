<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Enum;

/** Why TransportFactory chose the transport it chose. */
enum TransportReason: string
{
    /** Brevo is set, and a key was found. */
    case Live = 'live';
    /** The setting says "dryrun", which is the default. */
    case Configured = 'configured';
    /** WEBCON_NEWSLETTER_FORCE_DRYRUN=1: no setting can change it. */
    case Locked = 'locked';
    /** The setting says "brevo", but no key was found or the vault refused it. */
    case KeyMissing = 'key_missing';

    public function label(): string
    {
        return 'webcon_newsletter.domain:transportReason.' . $this->value;
    }
}
