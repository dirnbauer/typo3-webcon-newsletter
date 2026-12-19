<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\ClientTest;

use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Contract\ClientTestServiceInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\ClientTestReport;
use Webconsulting\WebconNewsletter\Domain\Dto\TestResult;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;

/**
 * The dry run's stand-in: sends nothing and shows drawn examples of what a report looks like. The
 * pictures do not show the issue.
 */
readonly class FixtureService implements ClientTestServiceInterface
{
    public const string IDENTIFIER = 'fixture';
    public const string INBOX = 'testing-inbox@example.org';
    private const string IMAGES = 'EXT:webcon_newsletter/Resources/Public/Images/ClientTest/';

    public function getIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    public function getLabel(): string
    {
        return 'webcon_newsletter.clienttests:service.fixture';
    }

    public function isAvailable(Site $site): bool
    {
        return true;
    }

    public function submit(Issue $issue, int $user): TestResult
    {
        return new TestResult(sent: [self::INBOX], dryRun: true);
    }

    public function report(Issue $issue): ClientTestReport
    {
        return new ClientTestReport('', [
            ['client' => 'Apple Mail, macOS, light', 'image' => self::IMAGES . 'example-desktop-light.svg', 'passed' => true],
            ['client' => 'Gmail, Android, dark', 'image' => self::IMAGES . 'example-phone-dark.svg', 'passed' => true],
            ['client' => 'Outlook, Windows', 'image' => self::IMAGES . 'example-desktop-plain.svg', 'passed' => false],
        ], true);
    }
}
