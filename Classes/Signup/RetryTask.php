<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\SiteFinder;
use Webconsulting\WebconNewsletter\Domain\Enum\ConsentState;

/** Run it every minute, from cron or as a scheduler task "Execute console commands". */
#[AsCommand('newsletter:signup:retry', 'Send sign-ups and withdrawals again that Brevo did not take, and check new confirmations.')]
final class RetryTask extends Command
{
    public function __construct(
        private readonly ConsentRepository $repository,
        private readonly RequestSender $sender,
        private readonly ConfirmationService $confirmationService,
        private readonly SiteFinder $siteFinder,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $now = time();
        $sent = 0;
        foreach ([...$this->repository->findDue($now), ...$this->repository->findUnverified($now)] as $record) {
            try {
                $site = $this->siteFinder->getSiteByIdentifier($record->siteIdentifier);
            } catch (SiteNotFoundException) {
                continue;
            }
            if (!$this->repository->claim($record, $now + RequestSender::CLAIM_SECONDS)) {
                continue;
            }
            match ($record->state) {
                ConsentState::Confirmed => $this->confirmationService->verify($site, $record),
                ConsentState::Withdrawn => $this->sender->sendWithdrawal($site, $record),
                default => $this->sender->sendRequest($site, $record),
            };
            $sent++;
        }
        $output->writeln(sprintf('%d records handled.', $sent), OutputInterface::VERBOSITY_VERBOSE);

        return self::SUCCESS;
    }
}
