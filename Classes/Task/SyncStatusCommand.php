<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Task;

use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Webconsulting\WebconNewsletter\Contract\HandoverServiceInterface;
use Webconsulting\WebconNewsletter\Domain\Enum\IssueState;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportErrorKind;
use Webconsulting\WebconNewsletter\Domain\Exception\TransportException;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Repository\IssueRepository;

/**
 * The only reader of states and statistics: Brevo allows 100 such calls an hour, so no module asks
 * when a page is opened.
 */
#[AsCommand('webcon-newsletter:sync-status', 'Reads state and statistics of scheduled and sent newsletter issues. Run it every 15 minutes.')]
class SyncStatusCommand extends Command
{
    /** After sending, the numbers are read once a day for two weeks. */
    private const int STATISTICS_FOR = 14 * 86400;
    /** A little less than a day, so a run that starts a minute early does not skip one. */
    private const int STATISTICS_EVERY = 86400 - 1800;

    public function __construct(
        private readonly IssueRepository $issues,
        private readonly HandoverServiceInterface $handover,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $failed = 0;
        $halted = [];
        foreach ($this->due() as $issue) {
            if (isset($halted[$issue->siteIdentifier])) {
                continue;
            }
            try {
                $after = $this->handover->synchronise($issue);
                $io->writeln(sprintf('Issue %d: %s', $issue->uid, $after->state === $issue->state ? $after->state->value : $issue->state->value . ' -> ' . $after->state->value));
            } catch (TransportException $exception) {
                $failed++;
                $io->writeln(sprintf('Issue %d: %s', $issue->uid, $exception->getMessage()));
                $this->logger->warning('Status of newsletter issue {issue} not read: {message}', ['issue' => $issue->uid, 'message' => $exception->getMessage()]);
                // The next call would get the same answer.
                if (in_array($exception->kind, [TransportErrorKind::RateLimited, TransportErrorKind::KeyRefused, TransportErrorKind::Unreachable, TransportErrorKind::Timeout], true)) {
                    $halted[$issue->siteIdentifier] = true;
                }
            }
        }

        return $failed === 0 ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * @return list<Issue>
     */
    private function due(): array
    {
        $now = time();

        return [
            ...$this->issues->findByState(IssueState::Scheduled),
            // A call that failed may have reached Brevo after all.
            ...array_filter($this->issues->findByState(IssueState::HandedOver), static fn(Issue $issue): bool => $issue->lastError !== ''),
            ...array_filter(
                $this->issues->findByState(IssueState::Sent),
                static fn(Issue $issue): bool => ($issue->sentAt?->getTimestamp() ?? 0) > $now - self::STATISTICS_FOR
                    && ($issue->statisticsReadAt?->getTimestamp() ?? 0) < $now - self::STATISTICS_EVERY,
            ),
        ];
    }
}
