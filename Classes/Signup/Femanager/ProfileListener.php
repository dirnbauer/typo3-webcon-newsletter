<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup\Femanager;

use In2code\Femanager\Domain\Model\User;
use In2code\Femanager\Event\BeforeUpdateUserEvent;
use In2code\Femanager\Event\FinalUpdateEvent;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Domain\Dto\SubscriptionResult;
use Webconsulting\WebconNewsletter\Domain\Enum\SignupSource;
use Webconsulting\WebconNewsletter\Domain\Enum\StatusPage;
use Webconsulting\WebconNewsletter\Domain\Enum\SubscriptionOutcome;
use Webconsulting\WebconNewsletter\Domain\Enum\WithdrawalSource;

/**
 * Follows the checkbox of the profile. The form showed the box as Brevo sees it, so only a box that
 * the member touched asks for something, or a new address for a subscription that exists.
 */
final class ProfileListener
{
    /** @var \WeakMap<User, array{email: string, isTicked: bool}> the saved profile before the change */
    private \WeakMap $before;

    public function __construct(
        private readonly AccountSubscription $accountSubscription,
        private readonly FormNotice $notice,
    ) {
        $this->before = new \WeakMap();
    }

    /**
     * A box without its tick counts at once, also where an administrator has to accept changes of a
     * profile: leaving the newsletter needs nobody's permission.
     */
    #[AsEventListener('webcon-newsletter/femanager-profile-before')]
    public function before(BeforeUpdateUserEvent $event): void
    {
        $user = $event->getUser();
        if (!$user instanceof User) {
            return;
        }
        $email = $user->_getCleanProperty('email');
        $before = ['email' => is_string($email) ? $email : '', 'isTicked' => SubscribeField::wasTicked($user)];
        $this->before[$user] = $before;
        $request = self::request();
        $site = $request?->getAttribute('site');
        if ($request !== null && $site instanceof Site && $before['isTicked'] && !SubscribeField::isTicked($user)) {
            $result = $this->accountSubscription->withdraw($site, (int)$user->getUid(), $before['email'], WithdrawalSource::Profile);
            // The same words when nothing was sent: they must not tell whether the address is on the list.
            $this->notice->show($request, 'edit', $result ?? new SubscriptionResult(SubscriptionOutcome::Withdrawn, StatusPage::Unsubscribed));
        }
    }

    #[AsEventListener('webcon-newsletter/femanager-profile')]
    public function after(FinalUpdateEvent $event): void
    {
        $user = $event->getUser();
        $before = $user instanceof User ? $this->before[$user] ?? null : null;
        $request = self::request();
        $site = $request?->getAttribute('site');
        if (!$user instanceof User || $before === null || $request === null || !$site instanceof Site || !SubscribeField::isTicked($user)) {
            return;
        }
        $uid = (int)$user->getUid();
        $isMoved = $before['isTicked'] && strcasecmp(trim($before['email']), trim($user->getEmail())) !== 0;
        if ($isMoved) {
            $this->accountSubscription->withdraw($site, $uid, $before['email'], WithdrawalSource::Profile);
        }
        if (($isMoved || !$before['isTicked']) && AccountSubscription::isActive($this->accountSubscription->state($site, $uid, $user->getEmail(), false)) !== true) {
            $this->notice->show($request, 'edit', $this->accountSubscription->request($request, $site, $user, SignupSource::FemanagerProfile));
        }
    }

    private static function request(): ?ServerRequestInterface
    {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;

        return $request instanceof ServerRequestInterface ? $request : null;
    }
}
