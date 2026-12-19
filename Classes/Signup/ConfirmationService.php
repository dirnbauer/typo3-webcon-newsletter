<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup;

use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Domain\Dto\Confirmation;
use Webconsulting\WebconNewsletter\Domain\Enum\ConsentState;
use Webconsulting\WebconNewsletter\Domain\Enum\DeliveryState;
use Webconsulting\WebconNewsletter\Domain\Enum\StatusPage;
use Webconsulting\WebconNewsletter\Domain\Exception\TransportException;
use Webconsulting\WebconNewsletter\Domain\Model\ConsentRecord;

/** What a person's arrival from Brevo's link means for the consent record. */
readonly class ConfirmationService
{
    /** Below the base of the site. */
    public const string PATH = '/_newsletter/confirm';

    /** How long Brevo is asked again about a confirmed contact it does not show in the list. */
    private const int VERIFY_SECONDS = 86400;

    public function __construct(
        private ConsentRepository $repository,
        private TokenService $tokenService,
        private ContactLookup $contactLookup,
    ) {}

    /** Safe to call any number of times: only the first arrival changes the record. */
    public function confirm(Site $site, string $token): Confirmation
    {
        $uid = $this->tokenService->recordUid($token, $site->getIdentifier());
        $record = $uid === null ? null : $this->repository->find($uid);
        if ($record === null || $record->siteIdentifier !== $site->getIdentifier() || !hash_equals($record->confirmTokenHash, $this->tokenService->hash($token))) {
            return new Confirmation(StatusPage::Expired);
        }
        $open = [ConsentState::Requested, ConsentState::Failed];
        if (in_array($record->state, $open, true) && $this->repository->update($record->uid, [
            'state' => ConsentState::Confirmed,
            'delivery' => DeliveryState::Sent,
            'confirmed_at' => time(),
            'next_attempt_at' => time() + 60,
            'error_code' => '',
        ], $open)) {
            $confirmed = $this->repository->find($record->uid);
            if ($confirmed !== null) {
                $this->verify($site, $confirmed);
            }

            return new Confirmation(StatusPage::Confirmed, $record->languageId);
        }
        // Read again: another request may have confirmed the record a moment ago.
        $state = $this->repository->find($record->uid)?->state;
        if ($state === ConsentState::Withdrawn && $record->confirmedAt === null) {
            // Brevo has just subscribed an address whose owner had taken the request back.
            $this->repository->update($record->uid, ['delivery' => DeliveryState::Queued, 'attempts' => 0, 'next_attempt_at' => time()], [ConsentState::Withdrawn]);
        }

        return new Confirmation($state === ConsentState::Confirmed ? StatusPage::Already : StatusPage::Expired, $record->languageId);
    }

    /** Asks Brevo whether the contact is in the lists. If not yet, the retry command asks again for a day. */
    public function verify(Site $site, ConsentRecord $record): void
    {
        $listIds = [];
        try {
            $listIds = $this->contactLookup->fresh($site, $record->email)->listIds ?? [];
        } catch (TransportException) {
            // The person has confirmed, whatever Brevo answers now.
        }
        if (array_diff($record->listIds, $listIds) === []) {
            $this->repository->update($record->uid, ['verified_at' => time(), 'next_attempt_at' => 0], [ConsentState::Confirmed]);

            return;
        }
        $age = time() - ($record->confirmedAt?->getTimestamp() ?? 0);
        $this->repository->update($record->uid, ['next_attempt_at' => $age > self::VERIFY_SECONDS ? 0 : time() + max(60, $age)], [ConsentState::Confirmed]);
    }
}
