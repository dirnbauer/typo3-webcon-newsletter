<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend\Wizard;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use Webconsulting\WebconNewsletter\Configuration\MasterData;
use Webconsulting\WebconNewsletter\Domain\Dto\TransportDecision;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;

/** What every step of the wizard knows about the request. */
final readonly class WizardContext
{
    /**
     * @param Issue|null $issue null only in step 1 of a new issue
     * @param int $storagePid the folder a new issue is created in
     */
    public function __construct(
        public Site $site,
        public ?Issue $issue,
        public MasterData $masterData,
        public TransportDecision $transport,
        public int $user,
        public int $storagePid,
        public ServerRequestInterface $request,
    ) {}

    public function issue(): Issue
    {
        return $this->issue ?? throw new \LogicException('This step needs an issue.', 1766180601);
    }

    public function language(): SiteLanguage
    {
        try {
            return $this->site->getLanguageById($this->issue->languageId ?? 0);
        } catch (\InvalidArgumentException) {
            return $this->site->getDefaultLanguage();
        }
    }

    public function with(Issue $issue): self
    {
        return new self($this->site, $issue, $this->masterData, $this->transport, $this->user, $this->storagePid, $this->request);
    }
}
