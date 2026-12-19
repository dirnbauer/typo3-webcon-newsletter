<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup;

use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Configuration\MasterDataFactory;
use Webconsulting\WebconNewsletter\Domain\Dto\ContactInfo;
use Webconsulting\WebconNewsletter\Domain\Dto\DoubleOptInRequest;
use Webconsulting\WebconNewsletter\Domain\Enum\ConsentState;
use Webconsulting\WebconNewsletter\Domain\Enum\DeliveryState;
use Webconsulting\WebconNewsletter\Domain\Enum\ErrorClass;
use Webconsulting\WebconNewsletter\Domain\Enum\SubscriptionOutcome;
use Webconsulting\WebconNewsletter\Domain\Enum\TrackingConsent;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportErrorKind;
use Webconsulting\WebconNewsletter\Domain\ErrorCode;
use Webconsulting\WebconNewsletter\Domain\Exception\TransportException;
use Webconsulting\WebconNewsletter\Domain\Model\ConsentRecord;

/**
 * Carries a stored consent record to Brevo: the double opt-in of a request, the removal from the
 * lists of a withdrawal. Used right after the form, by the retry command and by "Send again".
 */
#[Autoconfigure(public: true)]
readonly class RequestSender
{
    /** While one process talks to Brevo, no other takes the record. */
    public const int CLAIM_SECONDS = 120;

    public function __construct(
        private ConsentRepository $repository,
        private MasterDataFactory $masterDataFactory,
        private ContactLookup $contactLookup,
        private TokenService $tokenService,
        private ErrorClassifier $errorClassifier,
        private SignupLog $log,
    ) {}

    /**
     * "Send again" of the sign-up list, for a request or a withdrawal that failed or waits.
     *
     * @return bool false when the record is in a state that has nothing to send
     */
    public function sendAgain(Site $site, int $consentUid): bool
    {
        $record = $this->repository->find($consentUid);
        if ($record === null || $record->email === '' || $record->siteIdentifier !== $site->getIdentifier()) {
            return false;
        }
        $open = [DeliveryState::Queued, DeliveryState::GaveUp];
        $isRequest = $record->state === ConsentState::Failed || ($record->state === ConsentState::Requested && in_array($record->delivery, $open, true));
        $isWithdrawal = $record->state === ConsentState::Withdrawn && in_array($record->delivery, $open, true);
        if (!$isRequest && !$isWithdrawal) {
            return false;
        }
        $this->repository->update($consentUid, [
            'state' => $isRequest ? ConsentState::Requested : ConsentState::Withdrawn,
            'delivery' => DeliveryState::Queued,
            'attempts' => 0,
            'next_attempt_at' => time() + self::CLAIM_SECONDS,
        ], [$record->state]);
        $record = $this->repository->find($consentUid);
        if ($record !== null) {
            $isRequest ? $this->sendRequest($site, $record) : $this->sendWithdrawal($site, $record);
        }

        return true;
    }

    /**
     * @param array<string, string|int|float|bool> $attributes
     */
    public function sendRequest(Site $site, ConsentRecord $record, array $attributes = []): SubscriptionOutcome
    {
        try {
            $contact = $this->contactLookup->fresh($site, $record->email);
            $listIds = array_values(array_diff($record->listIds, $contact->listIds ?? []));
            if ($listIds === []) {
                return $this->alreadySubscribed($record);
            }
            $refusal = self::refusal($contact, $listIds);
            if ($refusal !== null) {
                $this->repository->update($record->uid, ['state' => ConsentState::Suppressed, 'delivery' => DeliveryState::None, 'error_code' => $refusal, 'next_attempt_at' => 0], [ConsentState::Requested]);
                $this->log->failure($record->siteIdentifier, $refusal, $record->uid);

                return SubscriptionOutcome::Suppressed;
            }
            $listIds = array_values(array_diff($listIds, $contact->unsubscribedListIds ?? []));
            $transport = $this->contactLookup->transport($site);
            $templateId = $this->templateId($site, $record->languageId);
            if ($templateId === 0 && $transport->isLive()) {
                return $this->failed($record, ErrorCode::TemplateMissing);
            }
            $transport->requestDoubleOptIn(new DoubleOptInRequest(
                email: $record->email,
                listIds: $listIds,
                templateId: $templateId,
                redirectionUrl: $this->confirmationUrl($site, $record),
                attributes: $attributes,
                trackingConsent: $record->trackingConsent === TrackingConsent::NotAsked ? null : $record->trackingConsent === TrackingConsent::Yes,
            ));
        } catch (TransportException $error) {
            if ($this->errorClassifier->isAlreadyKnown($error)) {
                $this->log->information($record->siteIdentifier, 'Newsletter sign-up: Brevo knows the contact already.', $record->uid);

                return $this->alreadySubscribed($record);
            }

            return $this->failed($record, $this->errorClassifier->classify($error), $error);
        }
        $this->log->accepted($record->siteIdentifier);
        $this->repository->update($record->uid, [
            'list_ids' => $listIds,
            'delivery' => DeliveryState::Sent,
            'attempts' => $record->attempts + 1,
            'next_attempt_at' => 0,
            'error_code' => '',
        ], [ConsentState::Requested]);

        return SubscriptionOutcome::Accepted;
    }

    public function sendWithdrawal(Site $site, ConsentRecord $record): SubscriptionOutcome
    {
        // Somebody who signed up again in the meantime stays on the list.
        $listIds = array_values(array_diff($record->listIds, $this->repository->listsAskedForAgain($record)));
        try {
            if ($listIds !== []) {
                $contact = $this->contactLookup->fresh($site, $record->email);
                $listIds = array_values(array_intersect($listIds, $contact->listIds ?? []));
            }
            if ($listIds !== []) {
                $this->contactLookup->transport($site)->removeFromLists($record->email, $listIds);
            }
        } catch (TransportException $error) {
            return $this->failed($record, $this->errorClassifier->classify($error), $error);
        } finally {
            $this->contactLookup->forget($site, $record->email);
        }
        $this->repository->update($record->uid, ['delivery' => DeliveryState::Sent, 'next_attempt_at' => 0, 'error_code' => '']);

        return SubscriptionOutcome::Withdrawn;
    }

    /** The template of a language. 0: no sign-up in this language can reach Brevo. */
    public function templateId(Site $site, int $languageId): int
    {
        return $this->masterDataFactory->forSite($site)->signup->templateId(self::languageCode($site, $languageId));
    }

    /**
     * Null: at least one of the lists may get the double opt-in.
     *
     * @param list<int> $listIds
     */
    private static function refusal(?ContactInfo $contact, array $listIds): ?ErrorCode
    {
        return match (true) {
            $contact === null => null,
            $contact->blocked => ErrorCode::Blocked,
            array_diff($listIds, $contact->unsubscribedListIds) === [] => ErrorCode::UnsubscribedEarlier,
            default => null,
        };
    }

    private function alreadySubscribed(ConsentRecord $record): SubscriptionOutcome
    {
        if ($record->attempts > 0) {
            // An earlier attempt got no answer, but its mail arrived and was confirmed.
            $this->repository->update($record->uid, ['state' => ConsentState::Confirmed, 'delivery' => DeliveryState::Sent, 'verified_at' => time(), 'next_attempt_at' => 0, 'error_code' => ''], [ConsentState::Requested]);
        } else {
            // Nothing to prove: an earlier sign-up did. The record goes, and the address with it.
            $this->repository->delete($record->uid);
        }

        return SubscriptionOutcome::AlreadySubscribed;
    }

    private function failed(ConsentRecord $record, ErrorCode $code, ?TransportException $error = null): SubscriptionOutcome
    {
        $attempts = $record->attempts + 1;
        $isWithdrawal = $record->state === ConsentState::Withdrawn;
        $wait = $code->isRetried() ? self::secondsToNextAttempt($attempts) : null;
        $gaveUp = $wait === null && $code->isRetried();
        $this->log->failure($record->siteIdentifier, $code, $record->uid, $error, $gaveUp);
        $fields = ['attempts' => $attempts, 'error_code' => $code];
        if ($wait !== null) {
            $fields += ['delivery' => DeliveryState::Queued, 'next_attempt_at' => time() + max($wait, $error->retryAfter ?? 0)];
        } else {
            $fields += ['delivery' => DeliveryState::GaveUp, 'next_attempt_at' => 0];
            if (!$isWithdrawal) {
                $fields['state'] = ConsentState::Failed;
            }
        }
        $this->repository->update($record->uid, $fields, [$isWithdrawal ? ConsentState::Withdrawn : ConsentState::Requested]);

        return match (true) {
            $wait !== null => SubscriptionOutcome::Queued,
            $code->errorClass() === ErrorClass::InputInvalid => SubscriptionOutcome::InvalidInput,
            default => SubscriptionOutcome::ConfigurationError,
        };
    }

    /** ErrorCode counts from the first failure, this from the last one. */
    private static function secondsToNextAttempt(int $attempts): ?int
    {
        $minutes = ErrorCode::RETRY_MINUTES[$attempts - 1] ?? null;

        return $minutes === null ? null : 60 * ($minutes - (ErrorCode::RETRY_MINUTES[$attempts - 2] ?? 0));
    }

    private function confirmationUrl(Site $site, ConsentRecord $record): string
    {
        $base = $site->getBase();
        if ($base->getHost() === '') {
            $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
            $params = $request instanceof ServerRequestInterface ? $request->getAttribute('normalizedParams') : null;
            if (!$params instanceof NormalizedParams) {
                throw new TransportException(TransportErrorKind::InvalidRequest, 'requestDoubleOptIn', brevoMessage: 'The base of the site has no host name, so a confirmation URL cannot be made here.');
            }
            $base = $base->withScheme($params->isHttps() ? 'https' : 'http')->withHost($params->getRequestHostOnly())->withPort($params->getRequestPort() ?: null);
        }

        return (string)$base
            ->withPath(rtrim($base->getPath(), '/') . ConfirmationService::PATH)
            ->withQuery('t=' . $this->tokenService->create($record));
    }

    private static function languageCode(Site $site, int $languageId): string
    {
        try {
            return $site->getLanguageById($languageId)->getLocale()->getLanguageCode();
        } catch (\InvalidArgumentException) {
            return $site->getDefaultLanguage()->getLocale()->getLanguageCode();
        }
    }
}
