<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use TYPO3\CMS\Core\Site\SiteFinder;
use Webconsulting\WebconNewsletter\Configuration\MasterDataFactory;
use Webconsulting\WebconNewsletter\Contract\EmailRendererInterface;
use Webconsulting\WebconNewsletter\Contract\PreflightCheckInterface;
use Webconsulting\WebconNewsletter\Contract\PreflightRunnerInterface;
use Webconsulting\WebconNewsletter\Contract\TransportFactoryInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightReport;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\CheckState;
use Webconsulting\WebconNewsletter\Domain\Enum\PreflightStage;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Repository\ItemRepository;
use Webconsulting\WebconNewsletter\Email\EmailDocumentFactory;

#[AsAlias(PreflightRunnerInterface::class)]
readonly class PreflightRunner implements PreflightRunnerInterface
{
    /**
     * @param iterable<PreflightCheckInterface> $checks
     */
    public function __construct(
        #[AutowireIterator('webcon_newsletter.preflight_check')]
        private iterable $checks,
        private SiteFinder $siteFinder,
        private MasterDataFactory $masterDataFactory,
        private TransportFactoryInterface $transportFactory,
        private ItemRepository $items,
        private EmailDocumentFactory $documentFactory,
        private EmailRendererInterface $renderer,
        private LoggerInterface $logger,
    ) {}

    public function run(Issue $issue, PreflightStage $stage = PreflightStage::Checks): PreflightReport
    {
        $site = $this->siteFinder->getSiteByIdentifier($issue->siteIdentifier);
        $document = $this->documentFactory->forIssue($issue);
        $context = new PreflightContext(
            issue: $issue,
            items: $this->items->findByIssue($issue->uid, false),
            site: $site,
            masterData: $this->masterDataFactory->forSite($site),
            document: $document,
            email: $this->renderer->render($document),
            transport: $this->transportFactory->decide($site),
            stage: $stage,
        );
        $checks = iterator_to_array($this->checks, false);
        usort($checks, static fn(PreflightCheckInterface $a, PreflightCheckInterface $b): int => $a->getPosition() <=> $b->getPosition());

        return new PreflightReport(array_map(fn(PreflightCheckInterface $check): PreflightResult => $this->runCheck($check, $context), $checks), new \DateTimeImmutable());
    }

    /** A check that breaks says nothing about the mail, so it blocks like one that failed. */
    private function runCheck(PreflightCheckInterface $check, PreflightContext $context): PreflightResult
    {
        try {
            return $check->check($context);
        } catch (\Exception $exception) {
            $this->logger->error('Newsletter check {check} broke on issue {issue}', ['check' => $check->getIdentifier(), 'issue' => $context->issue->uid, 'exception' => $exception]);

            return new PreflightResult($check->getIdentifier(), CheckState::Blocking, 'webcon_newsletter.preflight:broken', ['check' => $check->getIdentifier()]);
        }
    }
}
