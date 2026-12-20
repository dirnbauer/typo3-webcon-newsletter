<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup\Femanager;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use Webconsulting\WebconNewsletter\Domain\Dto\SubscriptionResult;
use Webconsulting\WebconNewsletter\Domain\Enum\StatusPage;

/** Says what happened to the newsletter, next to femanager's own message. */
readonly class FormNotice
{
    public function __construct(
        private FlashMessageService $flashMessageService,
        private LanguageServiceFactory $languageServiceFactory,
    ) {}

    /** @param string $plugin as in the name of its parameters: "registration", "edit" */
    public function show(ServerRequestInterface $request, string $plugin, SubscriptionResult $result): void
    {
        $label = match ($result->statusPage) {
            StatusPage::Pending => 'webcon_newsletter.femanager:notice.pending',
            StatusPage::Unsubscribed => 'webcon_newsletter.femanager:notice.unsubscribed',
            default => $result->errorCode?->visitorLabel() ?? 'webcon_newsletter.femanager:notice.error',
        };
        $language = $request->getAttribute('language');
        $labels = $language instanceof SiteLanguage ? $this->languageServiceFactory->createFromSiteLanguage($language) : $this->languageServiceFactory->create('en');
        $isDone = in_array($result->statusPage, [StatusPage::Pending, StatusPage::Unsubscribed], true);
        $this->flashMessageService->getMessageQueueByIdentifier('extbase.flashmessages.tx_femanager_' . $plugin)->enqueue(
            new FlashMessage($labels->sL($label), '', $isDone ? ContextualFeedbackSeverity::OK : ContextualFeedbackSeverity::ERROR, true),
        );
    }
}
