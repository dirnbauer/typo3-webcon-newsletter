<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Core\Http\JsonResponse;
use Webconsulting\WebconNewsletter\Backend\Access;
use Webconsulting\WebconNewsletter\Backend\Labels;
use Webconsulting\WebconNewsletter\Backend\SiteSelection;
use Webconsulting\WebconNewsletter\Contract\SummaryWriterInterface;
use Webconsulting\WebconNewsletter\Domain\Exception\NewsletterException;
use Webconsulting\WebconNewsletter\Domain\Repository\IssueRepository;
use Webconsulting\WebconNewsletter\Domain\Repository\ItemRepository;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * What the wizard asks for without a new page: one AI draft at a time, so the browser can count
 * "3 of 9" and one failure does not lose the rest.
 */
#[AsController]
final readonly class WizardApiController
{
    public function __construct(
        private SiteSelection $sites,
        private Access $access,
        private Labels $labels,
        private IssueRepository $issues,
        private ItemRepository $items,
        private SummaryWriterInterface $summaries,
    ) {}

    public function suggestAction(ServerRequestInterface $request): ResponseInterface
    {
        $body = Cast::map($request->getParsedBody());
        $issue = $this->issues->find(Cast::int($body['issue'] ?? 0));
        $item = $this->items->find(Cast::int($body['item'] ?? 0));
        if ($request->getMethod() !== 'POST' || $issue === null || $item === null || $item->issue !== $issue->uid
            || $this->sites->find($issue->siteIdentifier) === null || !$this->access->isLive() || !$this->access->canEdit($issue->pid)
        ) {
            return new JsonResponse(['ok' => false, 'message' => $this->labels->get('webcon_newsletter.wizard:error.issueGone')], 403);
        }
        try {
            $item = $this->summaries->suggest($issue, $item, $this->access->userId());
        } catch (NewsletterException $exception) {
            return new JsonResponse(['ok' => false, 'message' => $this->labels->get($exception->label(), $exception->arguments()) ?: $exception->getMessage()]);
        } catch (\Throwable) {
            return new JsonResponse(['ok' => false, 'message' => $this->labels->get('webcon_newsletter.ai:error.failed')]);
        }

        return new JsonResponse(['ok' => true, 'draft' => $item->aiDraft]);
    }
}
