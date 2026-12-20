<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Handover;

use Webconsulting\WebconNewsletter\Contract\EmailRendererInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\CampaignPayload;
use Webconsulting\WebconNewsletter\Domain\Enum\IssueState;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Email\EmailDocumentFactory;
use Webconsulting\WebconNewsletter\Email\TagEscaper;

/** What Brevo gets for an issue: the approved snapshot, or the mail as it is now for a test. */
readonly class CampaignPayloadFactory
{
    private const int NAME_LENGTH = 200;

    public function __construct(
        private EmailDocumentFactory $documentFactory,
        private EmailRendererInterface $renderer,
    ) {}

    public function create(Issue $issue, string $handoverUuid): CampaignPayload
    {
        $document = $this->documentFactory->forIssue($issue);
        $html = $issue->state !== IssueState::Draft && $issue->htmlSnapshot !== '' ? $issue->htmlSnapshot : $this->renderer->render($document)->html;

        return new CampaignPayload(
            name: mb_substr($issue->title, 0, self::NAME_LENGTH) . ' (' . $issue->issueDate->format('Y-m-d') . ')',
            senderId: $issue->senderId,
            subject: $issue->subject,
            htmlContent: $html,
            previewText: $document->preheader,
            replyTo: $issue->replyTo,
            listIds: $issue->listIds,
            segmentIds: $issue->segmentIds,
            exclusionListIds: $issue->exclusionListIds,
            tag: $handoverUuid,
            updateFormId: str_contains($html, TagEscaper::PREFERENCES) ? $document->footer->preferencesFormId : '',
        );
    }
}
