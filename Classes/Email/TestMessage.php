<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Email;

use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;
use Webconsulting\WebconNewsletter\Domain\Dto\EmailDocument;

/** One standalone proof. No provider tags, remote image fetches or local preview URLs. */
#[Exclude]
final class TestMessage
{
    private int $remaining = 15_000_000;
    private readonly string $localOrigin;
    public readonly Email $mail;

    public function __construct(EmailDocument $document, private readonly string $publicOrigin)
    {
        $base = $document->site->getBase();
        $this->localOrigin = $base->getScheme() . '://' . $base->getAuthority();
        $subject = $document->subject !== '' ? $document->subject : $document->title;
        $this->mail = (new Email())->subject('[Test ' . $document->issue->uid . '] ' . $subject);
    }

    public function link(string $url): string
    {
        return $url === $this->localOrigin || str_starts_with($url, $this->localOrigin . '/')
            ? $this->publicOrigin . substr($url, strlen($this->localOrigin))
            : $url;
    }

    public function embed(EmailImage $image): string
    {
        $file = $image->file;
        if ($file === null || !$file->getStorage()->isPublic() || $file->getSize() > $this->remaining) {
            throw new \RuntimeException('Cannot attach the newsletter image.');
        }
        $bytes = $file->getContents();
        $this->remaining -= strlen($bytes);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if ($this->remaining < 0 || !in_array($mime, ['image/jpeg', 'image/png'], true)) {
            throw new \RuntimeException('Invalid newsletter image.');
        }
        $part = (new DataPart($bytes, $file->getName(), $mime))->asInline();
        $this->mail->addPart($part);

        return 'cid:' . $part->getContentId();
    }
}
