<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup\Femanager;

use In2code\Femanager\Domain\Model\User;
use In2code\Femanager\Event\FinalCreateEvent;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Domain\Enum\SignupSource;

/** femanager calls this when a registration is finished, after its own confirmations. */
readonly class RegistrationListener
{
    public function __construct(
        private AccountSubscription $accountSubscription,
        private FormNotice $notice,
    ) {}

    #[AsEventListener('webcon-newsletter/femanager-registration')]
    public function __invoke(FinalCreateEvent $event): void
    {
        $user = $event->getUser();
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        $site = $request instanceof ServerRequestInterface ? $request->getAttribute('site') : null;
        if (!$user instanceof User || !$request instanceof ServerRequestInterface || !$site instanceof Site) {
            return;
        }
        if ($user->getTxFemanagerConfirmedbyuser()) {
            $this->accountSubscription->rememberProof((int)$user->getUid(), $user->getEmail());
        }
        if (SubscribeField::isTicked($user)) {
            $this->notice->show($request, 'registration', $this->accountSubscription->request($request, $site, $user, SignupSource::FemanagerRegistration));
        }
    }
}
