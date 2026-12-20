<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup\Femanager;

use In2code\Femanager\Domain\Model\User;
use In2code\Femanager\Event\DeleteUserEvent;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Domain\Enum\WithdrawalSource;

/** The newsletter ends with the account. */
readonly class DeleteListener
{
    public function __construct(
        private AccountSubscription $accountSubscription,
    ) {}

    #[AsEventListener('webcon-newsletter/femanager-delete')]
    public function __invoke(DeleteUserEvent $event): void
    {
        $user = $event->getUser();
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        $site = $request instanceof ServerRequestInterface ? $request->getAttribute('site') : null;
        if ($user instanceof User && $site instanceof Site) {
            // The saved address: the form to delete an account has no field for it.
            $email = $user->_getCleanProperty('email');
            $this->accountSubscription->withdraw($site, (int)$user->getUid(), is_string($email) ? $email : $user->getEmail(), WithdrawalSource::AccountDeleted);
        }
    }
}
