<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Contract;

use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Domain\Dto\SubscriptionRequest;
use Webconsulting\WebconNewsletter\Domain\Dto\SubscriptionResult;
use Webconsulting\WebconNewsletter\Domain\Dto\SubscriptionState;
use Webconsulting\WebconNewsletter\Domain\Dto\WithdrawalRequest;

/** The one way in and the one way out, whichever form a person uses. */
interface SubscriptionServiceInterface
{
    /** Asks Brevo to send the double opt-in mail. Never adds a contact to a list itself. */
    public function request(SubscriptionRequest $request): SubscriptionResult;

    /** Takes the address off the lists in Brevo and closes the consent record. */
    public function withdraw(WithdrawalRequest $request): SubscriptionResult;

    /** What Brevo knows: not subscribed, pending, subscribed, unsubscribed or blocked. */
    public function state(Site $site, #[\SensitiveParameter] string $email): SubscriptionState;
}
