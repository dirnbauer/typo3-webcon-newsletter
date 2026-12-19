<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Handover;

use Webconsulting\WebconNewsletter\Configuration\SecretResolver;
use Webconsulting\WebconNewsletter\Contract\HandoverServiceInterface;
use Webconsulting\WebconNewsletter\Contract\PreflightRunnerInterface;
use Webconsulting\WebconNewsletter\Domain\Enum\LogAction;
use Webconsulting\WebconNewsletter\Domain\IssueStateMachine;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Model\LogEntry;
use Webconsulting\WebconNewsletter\Domain\Repository\LogRepository;
use Webconsulting\WebconNewsletter\Tests\Functional\NewsletterTestCase;
use Webconsulting\WebconNewsletter\Tests\Support\FixturePreflight;

abstract class HandoverTestCase extends NewsletterTestCase
{
    protected const string KEY = 'xkeysib-not-a-real-key';

    protected array $testExtensionsToLoad = [
        __DIR__ . '/../../..',
        __DIR__ . '/../Fixtures/Extensions/newsletter_fixtures',
        __DIR__ . '/../Fixtures/Extensions/newsletter_handover',
    ];

    protected function tearDown(): void
    {
        putenv(SecretResolver::BREVO_ENVIRONMENT);
        parent::tearDown();
    }

    /** Brevo as transport, with a key that is none. Requests are answered by http(). */
    protected function connectBrevo(): void
    {
        $this->writeSite(['newsletter' => ['transport' => 'brevo']]);
        putenv(SecretResolver::BREVO_ENVIRONMENT . '=' . self::KEY);
    }

    protected function service(): HandoverServiceInterface
    {
        return $this->get(HandoverServiceInterface::class);
    }

    protected function checks(): FixturePreflight
    {
        $checks = $this->get(PreflightRunnerInterface::class);
        self::assertInstanceOf(FixturePreflight::class, $checks);

        return $checks;
    }

    /** An approved issue for tomorrow. */
    protected function approvedIssue(): Issue
    {
        return $this->service()->approve($this->createIssue(['send_at' => new \DateTimeImmutable('+1 day')]), 1);
    }

    protected function read(Issue $issue): Issue
    {
        return $this->get(IssueStateMachine::class)->get($issue->uid);
    }

    /**
     * @return list<LogAction>
     */
    protected function timeline(Issue $issue): array
    {
        return array_map(static fn(LogEntry $entry): LogAction => $entry->action, array_reverse($this->get(LogRepository::class)->findByIssue($issue->uid)));
    }

    /** Nothing the extension stored holds the key. */
    protected function assertNoKeyStored(): void
    {
        foreach (['tx_webconnewsletter_issue', 'tx_webconnewsletter_log', 'cache_webcon_newsletter'] as $table) {
            $rows = $this->getConnectionPool()->getConnectionForTable($table)->select(['*'], $table)->fetchAllAssociative();
            self::assertStringNotContainsString(self::KEY, serialize($rows), $table);
        }
    }
}
