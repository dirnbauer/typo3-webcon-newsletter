<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup;

use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use TYPO3\CMS\Core\Locking\LockFactory;
use TYPO3\CMS\Core\Locking\LockingStrategyInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Webconsulting\WebconNewsletter\Configuration\MasterDataFactory;
use Webconsulting\WebconNewsletter\Contract\SubscriptionServiceInterface;
use Webconsulting\WebconNewsletter\Contract\TransportFactoryInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\ConsentText;
use Webconsulting\WebconNewsletter\Domain\Dto\SubscriptionRequest;
use Webconsulting\WebconNewsletter\Domain\Dto\SubscriptionResult;
use Webconsulting\WebconNewsletter\Domain\Dto\SubscriptionState;
use Webconsulting\WebconNewsletter\Domain\Dto\WithdrawalRequest;
use Webconsulting\WebconNewsletter\Domain\Enum\ConsentState;
use Webconsulting\WebconNewsletter\Domain\Enum\DeliveryState;
use Webconsulting\WebconNewsletter\Domain\Enum\StatusPage;
use Webconsulting\WebconNewsletter\Domain\Enum\SubscriptionOutcome;
use Webconsulting\WebconNewsletter\Domain\Enum\SubscriptionStateName;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportReason;
use Webconsulting\WebconNewsletter\Domain\Enum\WithdrawalSource;
use Webconsulting\WebconNewsletter\Domain\ErrorCode;
use Webconsulting\WebconNewsletter\Domain\Exception\TransportException;
use Webconsulting\WebconNewsletter\Domain\Model\ConsentRecord;

/**
 * The privacy rule: whatever is known about an address, the form gets the same answer. Only a wrong
 * input, a missing consent and a broken configuration look different, and they say nothing about it.
 */
#[AsAlias(SubscriptionServiceInterface::class, public: true)]
readonly class SubscriptionService implements SubscriptionServiceInterface
{
    public function __construct(
        private ConsentRepository $repository,
        private MasterDataFactory $masterDataFactory,
        private TransportFactoryInterface $transportFactory,
        private RequestSender $sender,
        private SignupRateLimiter $rateLimiter,
        private TokenService $tokenService,
        private ContactLookup $contactLookup,
        private DemoToken $demoToken,
        private SignupLog $log,
        private LockFactory $lockFactory,
    ) {}

    public function request(SubscriptionRequest $request): SubscriptionResult
    {
        $siteIdentifier = $request->site->getIdentifier();
        $email = self::normalise($request->email);
        if (strlen($email) > 254 || !GeneralUtility::validEmail($email)) {
            return new SubscriptionResult(SubscriptionOutcome::InvalidInput, null, ErrorCode::AddressInvalid);
        }
        if (trim($request->consentText) === '') {
            return new SubscriptionResult(SubscriptionOutcome::ConsentMissing, null, ErrorCode::ConsentMissing);
        }
        if (!$this->rateLimiter->acceptsClient($siteIdentifier, $request->clientAddress)) {
            $this->log->failure($siteIdentifier, ErrorCode::TooManyAttempts);

            return new SubscriptionResult(SubscriptionOutcome::Suppressed, StatusPage::Pending, ErrorCode::TooManyAttempts);
        }
        // Before anything is asked about the address, so that everybody sees the same error.
        $listIds = $this->listIds($request->site, $request->listIds);
        $broken = $this->configurationError($request->site, $request->languageId, $listIds);
        $result = $this->locked($siteIdentifier, $email, fn(): SubscriptionResult => $broken === null
            ? $this->requestOnce($request, $email, $listIds)
            : $this->keepFailed($request, $email, $listIds, $broken));

        // Brevo refused the last request over the configuration: an address that needs no call to
        // Brevo must not stand out with a better answer.
        return $result->statusPage === StatusPage::Pending && $this->log->broken($siteIdentifier) !== null
            ? new SubscriptionResult($result->outcome, StatusPage::Error, $result->errorCode, $result->consentUid)
            : $result;
    }

    public function withdraw(WithdrawalRequest $request): SubscriptionResult
    {
        $email = self::normalise($request->email);
        if (!GeneralUtility::validEmail($email)) {
            return new SubscriptionResult(SubscriptionOutcome::InvalidInput, null, ErrorCode::AddressInvalid);
        }

        return $this->locked($request->site->getIdentifier(), $email, fn(): SubscriptionResult => $this->withdrawOnce($request, $email));
    }

    public function state(Site $site, #[\SensitiveParameter] string $email): SubscriptionState
    {
        $now = new \DateTimeImmutable();
        $email = self::normalise($email);
        if (!GeneralUtility::validEmail($email)) {
            return new SubscriptionState(SubscriptionStateName::NotSubscribed, [], $now);
        }
        $records = $this->repository->findActive($site->getIdentifier(), $email);
        $isPending = array_any($records, static fn(ConsentRecord $record): bool => $record->state === ConsentState::Requested);
        try {
            $contact = $this->contactLookup->cached($site, $email);
        } catch (TransportException) {
            return new SubscriptionState($isPending ? SubscriptionStateName::Pending : SubscriptionStateName::Unknown, [], $now);
        }
        $siteLists = $this->siteLists($site, $records);
        $subscribed = $contact === null || $contact->blocked ? [] : array_values(array_intersect($siteLists, $contact->listIds));
        $this->followBrevo($records, $subscribed);

        return new SubscriptionState(match (true) {
            $contact?->blocked === true => SubscriptionStateName::Blocked,
            $subscribed !== [] => SubscriptionStateName::Subscribed,
            $isPending => SubscriptionStateName::Pending,
            $contact !== null && array_intersect($siteLists, $contact->unsubscribedListIds) !== [] => SubscriptionStateName::Unsubscribed,
            default => SubscriptionStateName::NotSubscribed,
        }, $subscribed, $now);
    }

    /**
     * @param list<int> $listIds
     */
    private function requestOnce(SubscriptionRequest $request, #[\SensitiveParameter] string $email, array $listIds): SubscriptionResult
    {
        $siteIdentifier = $request->site->getIdentifier();
        $fields = $this->fields($request, $email, $listIds);
        $now = time();
        $lastMailAt = 0;
        foreach ($this->repository->findByAddress($siteIdentifier, $email, [ConsentState::Requested, ConsentState::Suppressed]) as $record) {
            $requestedAt = $record->requestedAt?->getTimestamp() ?? 0;
            if ($requestedAt <= $now - SignupRateLimiter::SECONDS_BETWEEN_MAILS) {
                continue;
            }
            if (array_diff($listIds, $record->listIds) === []) {
                // The button twice, or the back button.
                $this->demo($request->site, $record);

                return new SubscriptionResult(SubscriptionOutcome::Suppressed, StatusPage::Pending, $record->errorCode, $record->uid);
            }
            if ($record->state === ConsentState::Requested) {
                $lastMailAt = max($lastMailAt, $requestedAt, $record->nextAttemptAt?->getTimestamp() ?? 0);
            }
        }
        if (!$this->rateLimiter->acceptsAddress($siteIdentifier, $email)) {
            $this->log->failure($siteIdentifier, ErrorCode::TooManyAttempts);

            return new SubscriptionResult(SubscriptionOutcome::Suppressed, StatusPage::Pending, ErrorCode::TooManyAttempts);
        }
        // Stored before the call: if this process dies, the retry command sends it.
        $record = $this->repository->create([
            ...$fields,
            'state' => ConsentState::Requested,
            'delivery' => DeliveryState::Queued,
            'next_attempt_at' => $lastMailAt > 0 ? $lastMailAt + SignupRateLimiter::SECONDS_BETWEEN_MAILS : $now + RequestSender::CLAIM_SECONDS,
        ]);
        $record = $this->rememberToken($record);
        if ($lastMailAt > 0) {
            // Another list within ten minutes: one mail now, the next one later.
            return new SubscriptionResult(SubscriptionOutcome::Queued, StatusPage::Pending, null, $record->uid);
        }
        $outcome = $this->sender->sendRequest($request->site, $record);
        $this->contactLookup->forget($request->site, $email);
        $stored = $this->repository->find($record->uid);
        if ($outcome === SubscriptionOutcome::InvalidInput) {
            // Brevo knows no such address. It is an input error like any other, not a sign-up.
            $this->repository->delete($record->uid);

            return new SubscriptionResult($outcome, null, $stored->errorCode ?? ErrorCode::AddressRefused);
        }
        if ($outcome === SubscriptionOutcome::Accepted) {
            $this->demo($request->site, $record);
        }

        return new SubscriptionResult(
            $outcome,
            $outcome === SubscriptionOutcome::ConfigurationError ? StatusPage::Error : StatusPage::Pending,
            $stored?->errorCode,
            $stored->uid ?? 0,
        );
    }

    /**
     * The request waits for somebody who repairs the configuration and presses "Send again".
     *
     * @param list<int> $listIds
     */
    private function keepFailed(SubscriptionRequest $request, #[\SensitiveParameter] string $email, array $listIds, ErrorCode $code): SubscriptionResult
    {
        $this->log->failure($request->site->getIdentifier(), $code);
        foreach ($this->repository->findByAddress($request->site->getIdentifier(), $email, [ConsentState::Failed]) as $record) {
            if (array_diff($listIds, $record->listIds) === []) {
                return new SubscriptionResult(SubscriptionOutcome::ConfigurationError, StatusPage::Error, $code, $record->uid);
            }
        }
        $record = $this->rememberToken($this->repository->create([
            ...$this->fields($request, $email, $listIds),
            'state' => ConsentState::Failed,
            'delivery' => DeliveryState::GaveUp,
            'error_code' => $code,
        ]));

        return new SubscriptionResult(SubscriptionOutcome::ConfigurationError, StatusPage::Error, $code, $record->uid);
    }

    private function withdrawOnce(WithdrawalRequest $request, #[\SensitiveParameter] string $email): SubscriptionResult
    {
        $site = $request->site;
        $records = $this->repository->findByAddress($site->getIdentifier(), $email, [ConsentState::Requested, ConsentState::Confirmed, ConsentState::Failed]);
        $closed = [];
        $covered = [];
        foreach ($records as $record) {
            $leaving = $request->listIds === [] ? $record->listIds : array_values(array_intersect($record->listIds, $request->listIds));
            if ($leaving === []) {
                continue;
            }
            $staying = array_values(array_diff($record->listIds, $leaving));
            if ($staying !== []) {
                $this->repository->update($record->uid, ['list_ids' => $staying]);
                $record = $this->repository->split($record, ...$leaving);
            }
            $closed[] = $record;
            $covered = [...$covered, ...$leaving];
        }
        // Somebody who came onto the list without a form of this site has no record yet.
        $missing = array_values(array_diff($request->listIds ?: ($records === [] ? $this->siteLists($site, []) : []), $covered));
        if ($missing !== []) {
            $closed[] = $this->repository->create([
                'pid' => $this->masterDataFactory->forSite($site)->storagePid,
                'site_identifier' => $site->getIdentifier(),
                'email' => $email,
                'list_ids' => $missing,
                'state' => ConsentState::Withdrawn,
            ]);
        }
        foreach ($closed as $record) {
            $this->repository->update($record->uid, [
                'state' => ConsentState::Withdrawn,
                'withdrawn_at' => time(),
                'withdrawal_source' => $request->source,
                'delivery' => DeliveryState::Queued,
                'attempts' => 0,
                'next_attempt_at' => time() + RequestSender::CLAIM_SECONDS,
                'error_code' => '',
            ]);
        }
        $result = new SubscriptionResult(SubscriptionOutcome::Withdrawn, StatusPage::Unsubscribed);
        foreach ($closed as $record) {
            $stored = $this->repository->find($record->uid);
            if ($stored === null) {
                continue;
            }
            $outcome = $this->sender->sendWithdrawal($site, $stored);
            if ($result->outcome === SubscriptionOutcome::Withdrawn) {
                $result = new SubscriptionResult(
                    $outcome,
                    in_array($outcome, [SubscriptionOutcome::Withdrawn, SubscriptionOutcome::Queued], true) ? StatusPage::Unsubscribed : StatusPage::Error,
                    $this->repository->find($record->uid)?->errorCode,
                    $record->uid,
                );
            }
        }

        return $result;
    }

    /**
     * Brevo holds the truth: an unsubscribe made there closes the record, a confirmation whose way
     * back was interrupted completes it.
     *
     * @param list<ConsentRecord> $records
     * @param list<int> $subscribed
     */
    private function followBrevo(array $records, array $subscribed): void
    {
        foreach ($records as $record) {
            $inList = array_intersect($record->listIds, $subscribed) !== [];
            if ($inList && $record->verifiedAt === null && $record->delivery === DeliveryState::Sent) {
                $this->repository->update($record->uid, ['state' => ConsentState::Confirmed, 'verified_at' => time(), 'next_attempt_at' => 0], [$record->state]);
            } elseif (!$inList && $record->verifiedAt !== null) {
                $this->repository->update($record->uid, ['state' => ConsentState::Withdrawn, 'withdrawn_at' => time(), 'withdrawal_source' => WithdrawalSource::Brevo], [ConsentState::Confirmed]);
            }
        }
    }

    /**
     * @param list<int> $listIds
     */
    private function configurationError(Site $site, int $languageId, array $listIds): ?ErrorCode
    {
        $decision = $this->transportFactory->decide($site);

        return match (true) {
            $decision->reason === TransportReason::KeyMissing => ErrorCode::KeyMissingOrRefused,
            $listIds === [] => ErrorCode::ListMissing,
            $decision->isLive() && $this->sender->templateId($site, $languageId) === 0 => ErrorCode::TemplateMissing,
            default => null,
        };
    }

    /**
     * @param list<int> $listIds
     *
     * @return list<int>
     */
    private function listIds(Site $site, array $listIds): array
    {
        $listIds = $listIds ?: $this->masterDataFactory->forSite($site)->signup->listIds;

        // The demo works without any configuration, on the first of its fictional lists.
        return $listIds !== [] || $this->transportFactory->decide($site)->isLive() ? array_values(array_unique($listIds)) : [1];
    }

    /**
     * Every list a person can get onto through this site.
     *
     * @param list<ConsentRecord> $records
     *
     * @return list<int>
     */
    private function siteLists(Site $site, array $records): array
    {
        $signup = $this->masterDataFactory->forSite($site)->signup;

        return array_values(array_unique([
            ...$this->listIds($site, []),
            ...$signup->femanagerListIds,
            ...$signup->topicListIds,
            ...array_merge(...array_map(static fn(ConsentRecord $record): array => $record->listIds, $records)),
        ]));
    }

    /**
     * @param list<int> $listIds
     *
     * @return array<string, mixed>
     */
    private function fields(SubscriptionRequest $request, #[\SensitiveParameter] string $email, array $listIds): array
    {
        $masterData = $this->masterDataFactory->forSite($request->site);

        return [
            'pid' => $masterData->storagePid,
            'site_identifier' => $request->site->getIdentifier(),
            'email' => $email,
            'list_ids' => $listIds,
            'source' => $request->source,
            'source_reference' => mb_substr($request->sourceReference, 0, 255),
            'page_uid' => $request->pageUid,
            'sys_language_uid' => $request->languageId,
            'fe_user' => $request->frontendUser,
            'consent_text' => $request->consentText,
            'consent_text_hash' => ConsentText::hashOf($request->consentText),
            'tracking_consent' => $request->trackingConsent,
            'ip_address' => $masterData->signup->storeIp ? mb_substr($request->clientAddress, 0, 45) : '',
            'requested_at' => time(),
            'attributes' => $request->attributes ?: null,
        ];
    }

    private function rememberToken(ConsentRecord $record): ConsentRecord
    {
        $this->repository->update($record->uid, ['confirm_token_hash' => $this->tokenService->hash($this->tokenService->create($record))]);

        return $this->repository->find($record->uid) ?? $record;
    }

    private function demo(Site $site, ConsentRecord $record): void
    {
        if (!$this->transportFactory->decide($site)->isLive()) {
            $this->demoToken->keep($this->tokenService->create($record));
        }
    }

    /**
     * One change per address at a time: a double click must not send two mails.
     *
     * @param \Closure(): SubscriptionResult $work
     */
    private function locked(string $siteIdentifier, #[\SensitiveParameter] string $email, \Closure $work): SubscriptionResult
    {
        $lock = $this->lockFactory->createLocker('webcon_newsletter_' . $this->tokenService->pseudonym($siteIdentifier, $email));
        $lock->acquire(LockingStrategyInterface::LOCK_CAPABILITY_EXCLUSIVE);
        try {
            return $work();
        } finally {
            $lock->release();
        }
    }

    /** Lower case and trimmed. Plus addresses and dots stay as typed. */
    private static function normalise(#[\SensitiveParameter] string $email): string
    {
        return mb_strtolower(trim($email));
    }
}
