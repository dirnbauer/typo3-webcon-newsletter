<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit\Source;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconNewsletter\Source\UrlBuilder;

final class UrlBuilderTest extends TestCase
{
    #[Test]
    public function onlyAbsoluteHttpsAddressesArePublic(): void
    {
        self::assertTrue(UrlBuilder::isPublic('https://example.org/de/'));
        foreach (['', '/de/', '//example.org/', 'http://example.org/', 'javascript:alert(1)', 'https:///x'] as $url) {
            self::assertFalse(UrlBuilder::isPublic($url), $url);
        }
    }
}
