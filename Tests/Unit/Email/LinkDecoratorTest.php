<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit\Email;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconNewsletter\Configuration\UtmData;
use Webconsulting\WebconNewsletter\Email\LinkDecorator;

final class LinkDecoratorTest extends TestCase
{
    #[Test]
    public function marksLinksToTheSiteAndLeavesOthersAlone(): void
    {
        $decorator = new LinkDecorator();
        $site = EmailFixture::site();
        $utm = new UtmData(true, 'newsletter', 'email', '2027-01');
        $tail = 'utm_source=newsletter&utm_medium=email&utm_campaign=2027-01';

        self::assertSame('https://newsletter.example/a?' . $tail, $decorator->decorate('https://newsletter.example/a', $site, $utm));
        self::assertSame('https://newsletter.example/a?b=1&' . $tail . '#top', $decorator->decorate('https://newsletter.example/a?b=1#top', $site, $utm));
        self::assertSame('https://NEWSLETTER.example/a?' . $tail, $decorator->decorate('https://NEWSLETTER.example/a', $site, $utm));
        self::assertSame('https://other.example/a', $decorator->decorate('https://other.example/a', $site, $utm));
        self::assertSame('https://sub.newsletter.example/a', $decorator->decorate('https://sub.newsletter.example/a', $site, $utm));
        // What an editor set stays.
        self::assertSame('https://newsletter.example/a?utm_source=x&utm_medium=email&utm_campaign=2027-01', $decorator->decorate('https://newsletter.example/a?utm_source=x', $site, $utm));
        self::assertSame('https://newsletter.example/a', $decorator->decorate('https://newsletter.example/a', $site, new UtmData(false)));
        self::assertSame('https://newsletter.example/a?utm_source=newsletter&utm_medium=email', $decorator->decorate('https://newsletter.example/a', $site, new UtmData()));
    }

    #[Test]
    public function acceptsAbsoluteHttpsOnly(): void
    {
        $decorator = new LinkDecorator();
        $site = EmailFixture::site();
        $utm = new UtmData(false);
        foreach (['', '/relative', 'relative.html', 'http://newsletter.example/', '//newsletter.example/', 'javascript:alert(1)', 'mailto:a@example.org', 'https:///nohost'] as $url) {
            self::assertSame('', $decorator->decorate($url, $site, $utm), $url);
        }
        self::assertSame('mailto:office@example.org', $decorator->editorial('mailto:office@example.org', $site, $utm));
        self::assertSame('', $decorator->editorial('mailto:', $site, $utm));
        self::assertSame('', $decorator->editorial('tel:+431', $site, $utm));
    }
}
