<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Support;

use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mime\Email;
use Webconsulting\WebconNewsletter\Transport\SingleTestMail;

/** The functional test container cannot connect to Gmail. */
final class GmailRecorder extends SingleTestMail
{
    public ?Email $mail = null;
    public ?Envelope $envelope = null;

    protected function deliver(Email $mail, Envelope $envelope, #[\SensitiveParameter] string $password): void
    {
        $this->mail = $mail;
        $this->envelope = $envelope;
    }
}
