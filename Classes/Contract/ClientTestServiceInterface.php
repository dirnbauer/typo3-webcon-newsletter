<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Contract;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Domain\Dto\ClientTestReport;
use Webconsulting\WebconNewsletter\Domain\Dto\TestResult;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;

/** A service that shows an issue in real mail programs. Implementing the interface registers it. */
#[AutoconfigureTag('webcon_newsletter.client_test')]
interface ClientTestServiceInterface
{
    /** Stable key, the value of "newsletter.clientTest.service". */
    public function getIdentifier(): string;

    /** Label reference. */
    public function getLabel(): string;

    /** Everything the service needs is set for this site. */
    public function isAvailable(Site $site): bool;

    /** Sends the issue to the service. */
    public function submit(Issue $issue, int $user): TestResult;

    public function report(Issue $issue): ClientTestReport;
}
