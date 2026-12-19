<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\ClientTest;

use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use Webconsulting\WebconNewsletter\Configuration\MasterDataFactory;
use Webconsulting\WebconNewsletter\Contract\ClientTestServiceInterface;
use Webconsulting\WebconNewsletter\Contract\HandoverServiceInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\ClientTestReport;
use Webconsulting\WebconNewsletter\Domain\Dto\TestResult;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;

/**
 * Works with every provider that gives an account an address to send to: Brevo's test send goes to
 * that address, so the service gets the mail exactly as Brevo builds it. No key of the service is
 * needed in TYPO3.
 */
readonly class ManualInboxService implements ClientTestServiceInterface
{
    public const string IDENTIFIER = 'inbox';

    public function __construct(
        private MasterDataFactory $masterDataFactory,
        private SiteFinder $siteFinder,
        private HandoverServiceInterface $handover,
    ) {}

    public function getIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    public function getLabel(): string
    {
        return 'webcon_newsletter.clienttests:service.inbox';
    }

    public function isAvailable(Site $site): bool
    {
        return filter_var($this->masterDataFactory->forSite($site)->clientTest->inboxAddress, FILTER_VALIDATE_EMAIL) !== false;
    }

    public function submit(Issue $issue, int $user): TestResult
    {
        $site = $this->siteFinder->getSiteByIdentifier($issue->siteIdentifier);

        return $this->handover->sendTest($issue, [$this->masterDataFactory->forSite($site)->clientTest->inboxAddress], $user);
    }

    public function report(Issue $issue): ClientTestReport
    {
        $site = $this->siteFinder->getSiteByIdentifier($issue->siteIdentifier);

        return new ClientTestReport($this->masterDataFactory->forSite($site)->clientTest->reportUrl);
    }
}
