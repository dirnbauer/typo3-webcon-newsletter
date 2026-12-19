<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Email;

use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Webconsulting\WebconNewsletter\Contract\EmailRendererInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\EmailDocument;
use Webconsulting\WebconNewsletter\Domain\Dto\RenderedEmail;

/** Placeholder of package 0, replaced by the package that owns this file. */
#[AsAlias(EmailRendererInterface::class)]
readonly class EmailRenderer implements EmailRendererInterface
{
    public function render(EmailDocument $document): RenderedEmail
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }
}
