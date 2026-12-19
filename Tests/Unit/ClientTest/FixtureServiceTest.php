<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit\ClientTest;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconNewsletter\ClientTest\FixtureService;
use Webconsulting\WebconNewsletter\Tests\Unit\Email\EmailFixture;

final class FixtureServiceTest extends TestCase
{
    #[Test]
    public function theReportIsMarkedAsExampleAndItsPicturesExist(): void
    {
        $issue = EmailFixture::document()->issue;
        $service = new FixtureService();

        $result = $service->submit($issue, 1);
        $report = $service->report($issue);

        self::assertTrue($result->dryRun);
        self::assertSame([FixtureService::INBOX], $result->sent);
        self::assertStringEndsWith('@example.org', FixtureService::INBOX);
        self::assertTrue($report->example);
        self::assertSame('', $report->url);
        self::assertCount(3, $report->screenshots);
        foreach ($report->screenshots as $shot) {
            $file = str_replace('EXT:webcon_newsletter/', __DIR__ . '/../../../', $shot['image']);
            self::assertFileExists($file);
            self::assertStringContainsString('EXAMPLE', (string)file_get_contents($file), 'the picture itself says that it is an example');
        }
    }
}
