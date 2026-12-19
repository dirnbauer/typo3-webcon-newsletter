<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Contract;

use Webconsulting\WebconNewsletter\Domain\Dto\EmailDocument;
use Webconsulting\WebconNewsletter\Domain\Dto\RenderedEmail;

/**
 * Turns a document into the HTML and the text of the mail. The same document gives the same bytes:
 * an approval is tied to the hash of the HTML, so nothing random and no "now" may get in.
 */
interface EmailRendererInterface
{
    public function render(EmailDocument $document): RenderedEmail;
}
