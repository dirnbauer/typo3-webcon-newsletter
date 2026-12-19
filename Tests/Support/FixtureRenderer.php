<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Support;

use Webconsulting\WebconNewsletter\Contract\EmailRendererInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\EmailDocument;
use Webconsulting\WebconNewsletter\Domain\Dto\EmailItem;
use Webconsulting\WebconNewsletter\Domain\Dto\RenderedEmail;

/** A mail with everything the checks look for, and nothing else. */
final readonly class FixtureRenderer implements EmailRendererInterface
{
    public function render(EmailDocument $document): RenderedEmail
    {
        $items = implode('', array_map(
            static fn(EmailItem $item): string => '<h2>' . htmlspecialchars($item->title) . '</h2><p>' . htmlspecialchars($item->text) . '</p><a href="' . htmlspecialchars($item->url) . '">More</a>',
            $document->items,
        ));
        $html = '<html><body><h1>' . htmlspecialchars($document->subject) . '</h1>' . $document->introHtml . $items . '<a href="{{ unsubscribe }}">Unsubscribe</a></body></html>';

        return new RenderedEmail($html, strip_tags($items) . "\n{{ unsubscribe }}");
    }
}
