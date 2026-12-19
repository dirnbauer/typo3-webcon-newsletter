<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\SiteFinder;
use Webconsulting\WebconNewsletter\Configuration\MasterDataFactory;
use Webconsulting\WebconNewsletter\Configuration\SignupData;
use Webconsulting\WebconNewsletter\Contract\SubscriptionServiceInterface;
use Webconsulting\WebconNewsletter\Domain\Enum\ConsentState;
use Webconsulting\WebconNewsletter\Domain\Enum\DeliveryState;

/** Run it once a day, from cron or as a scheduler task "Execute console commands". */
#[AsCommand('newsletter:signup:expire', 'Remove the address from sign-ups that nobody confirmed within their lifetime.')]
final class ExpireCommand extends Command
{
    public function __construct(
        private readonly ConsentRepository $repository,
        private readonly MasterDataFactory $masterDataFactory,
        private readonly SubscriptionServiceInterface $subscriptionService,
        private readonly SiteFinder $siteFinder,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $expired = 0;
        foreach ($this->repository->siteIdentifiers() as $siteIdentifier) {
            try {
                $site = $this->siteFinder->getSiteByIdentifier($siteIdentifier);
                $days = $this->masterDataFactory->forSite($site)->signup->requestLifetimeDays;
            } catch (SiteNotFoundException) {
                $site = null;
                $days = (new SignupData())->requestLifetimeDays;
            }
            foreach ($this->repository->findUnconfirmed($siteIdentifier, time() - $days * 86400) as $record) {
                if ($site !== null && $record->state === ConsentState::Requested && $record->delivery === DeliveryState::Sent) {
                    // Somebody may have confirmed and closed the browser before the way back: then
                    // this completes the record, and the update below does not touch it.
                    $this->subscriptionService->state($site, $record->email);
                }
                if ($this->repository->update($record->uid, [
                    'state' => ConsentState::Expired,
                    'email' => '',
                    'ip_address' => '',
                    'delivery' => DeliveryState::None,
                    'next_attempt_at' => 0,
                ], [ConsentState::Requested, ConsentState::Suppressed, ConsentState::Failed])) {
                    $expired++;
                }
            }
        }
        $output->writeln(sprintf('%d sign-ups expired.', $expired));

        return self::SUCCESS;
    }
}
