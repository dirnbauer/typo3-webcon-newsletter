<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Configuration\MasterData;
use Webconsulting\WebconNewsletter\Domain\Enum\PreflightStage;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Model\IssueItem;

/** Everything a check may look at. The e-mail is rendered once for all checks. */
final readonly class PreflightContext
{
    /**
     * @param list<IssueItem> $items the items that will be sent, in order
     */
    public function __construct(
        public Issue $issue,
        public array $items,
        public Site $site,
        public MasterData $masterData,
        public EmailDocument $document,
        public RenderedEmail $email,
        public TransportDecision $transport,
        public PreflightStage $stage,
    ) {}
}
