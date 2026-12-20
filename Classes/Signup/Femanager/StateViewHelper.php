<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup\Femanager;

use In2code\Femanager\Domain\Model\User;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;
use Webconsulting\WebconNewsletter\Domain\Enum\StatusPage;
use Webconsulting\WebconNewsletter\Domain\Enum\SubscriptionStateName;
use Webconsulting\WebconNewsletter\Signup\ConsentTextProvider;
use Webconsulting\WebconNewsletter\Signup\Page\StatusPageResolver;

/**
 * What the checkbox shows: the consent text, the purpose line and, for a member, the state. The box
 * of the member follows Brevo: it is corrected before the form is built.
 *
 * {newsletter:state(user: user)} returns consent, purpose, state (key of the label, empty without an
 * account) and inbox (address of "Please check your inbox", only while a confirmation is pending).
 */
final class StateViewHelper extends AbstractViewHelper
{
    public function __construct(
        private readonly AccountSubscription $accountSubscription,
        private readonly ConsentTextProvider $consentTextProvider,
        private readonly StatusPageResolver $statusPageResolver,
    ) {}

    public function initializeArguments(): void
    {
        $this->registerArgument('user', User::class, 'The member, or nothing in a registration');
    }

    /**
     * @return array{consent: string, purpose: string, state: string, inbox: string}
     */
    public function render(): array
    {
        $context = $this->renderingContext;
        $request = $context?->hasAttribute(ServerRequestInterface::class) === true ? $context->getAttribute(ServerRequestInterface::class) : null;
        $site = $request?->getAttribute('site');
        if (!$site instanceof Site) {
            return ['consent' => '', 'purpose' => '', 'state' => '', 'inbox' => ''];
        }
        $language = $request?->getAttribute('language');
        $languageId = $language instanceof SiteLanguage ? $language->getLanguageId() : 0;
        $text = $this->consentTextProvider->forLanguage($site, $languageId);
        $user = $this->arguments['user'];
        $state = $user instanceof User && (int)$user->getUid() > 0 ? $this->follow($site, $user) : null;

        return [
            'consent' => $text->consent,
            'purpose' => $text->purpose,
            'state' => match ($state) {
                null => '',
                SubscriptionStateName::Subscribed => 'state.subscribed',
                SubscriptionStateName::Pending => 'state.pending',
                SubscriptionStateName::Unknown => 'state.unknown',
                default => 'state.not_subscribed',
            },
            'inbox' => $state === SubscriptionStateName::Pending ? (string)$this->statusPageResolver->uri($site, $languageId, StatusPage::Pending) : '',
        ];
    }

    private function follow(Site $site, User $user): SubscriptionStateName
    {
        $uid = (int)$user->getUid();
        $email = $user->_getCleanProperty('email');
        $state = $this->accountSubscription->state($site, $uid, is_string($email) ? $email : $user->getEmail(), SubscribeField::wasTicked($user));
        $isActive = AccountSubscription::isActive($state);
        if ($isActive !== null && $isActive !== SubscribeField::wasTicked($user)) {
            $this->accountSubscription->saveBox($uid, $isActive);
            SubscribeField::correct($user, $isActive);
        }

        return $state;
    }
}
