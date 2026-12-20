<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup\Femanager;

use In2code\Femanager\Domain\Model\User;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Frontend\Page\PageInformation;
use Webconsulting\WebconNewsletter\Configuration\MasterDataFactory;
use Webconsulting\WebconNewsletter\Contract\SubscriptionServiceInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\SubscriptionRequest;
use Webconsulting\WebconNewsletter\Domain\Dto\SubscriptionResult;
use Webconsulting\WebconNewsletter\Domain\Dto\WithdrawalRequest;
use Webconsulting\WebconNewsletter\Domain\Enum\ConsentState;
use Webconsulting\WebconNewsletter\Domain\Enum\SignupSource;
use Webconsulting\WebconNewsletter\Domain\Enum\StatusPage;
use Webconsulting\WebconNewsletter\Domain\Enum\SubscriptionStateName;
use Webconsulting\WebconNewsletter\Domain\Enum\WithdrawalSource;
use Webconsulting\WebconNewsletter\Domain\Model\ConsentRecord;
use Webconsulting\WebconNewsletter\Signup\ConsentRepository;
use Webconsulting\WebconNewsletter\Signup\ConsentTextProvider;

/**
 * The newsletter of one account.
 *
 * A member can type any address into the profile, and femanager does not ask the new address. So the
 * account sees and ends the subscription of an address only when the address is proven to be the
 * member's: by the link in femanager's registration mail, or by the link in Brevo's mail. For any
 * other address it knows no more than what was asked through the account itself.
 */
readonly class AccountSubscription
{
    private const string TABLE = 'fe_users';

    public function __construct(
        private SubscriptionServiceInterface $subscriptionService,
        private ConsentRepository $consentRepository,
        private ConsentTextProvider $consentTextProvider,
        private MasterDataFactory $masterDataFactory,
        private ConnectionPool $connectionPool,
    ) {}

    /** @param bool $isTicked the saved box of the account */
    public function state(Site $site, int $userUid, #[\SensitiveParameter] string $email, bool $isTicked): SubscriptionStateName
    {
        if ($this->isProven($site, $userUid, $email)) {
            return $this->subscriptionService->state($site, $email)->name;
        }

        // Follows the box and not the records: an address on the list leaves none, and the answer must
        // not tell the two apart.
        return $isTicked || $this->isRequested($site, $userUid, $email) ? SubscriptionStateName::Pending : SubscriptionStateName::NotSubscribed;
    }

    public function request(ServerRequestInterface $request, Site $site, User $user, SignupSource $source): SubscriptionResult
    {
        $language = $request->getAttribute('language');
        $languageId = $language instanceof SiteLanguage ? $language->getLanguageId() : 0;
        $page = $request->getAttribute('frontend.page.information');
        $params = $request->getAttribute('normalizedParams');
        $consent = $this->consentTextProvider->forLanguage($site, $languageId);

        $result = $this->subscriptionService->request(new SubscriptionRequest(
            site: $site,
            email: $user->getEmail(),
            source: $source,
            sourceReference: 'femanager',
            pageUid: $page instanceof PageInformation ? $page->getId() : 0,
            languageId: $languageId,
            consentText: trim($consent->consent . "\n" . $consent->purpose),
            listIds: $this->masterDataFactory->forSite($site)->signup->femanagerListIds,
            frontendUser: (int)$user->getUid(),
            // An administrator who accepts a registration is not the person who signed up.
            clientAddress: $params instanceof NormalizedParams && !$user->getTxFemanagerConfirmedbyadmin() ? $params->getRemoteAddress() : '',
        ));
        if ($result->statusPage !== StatusPage::Pending) {
            // The box must not promise what did not happen.
            $this->saveBox((int)$user->getUid(), false);
        }

        return $result;
    }

    /**
     * @return SubscriptionResult|null null: nothing was sent, because nothing is subscribed or the
     *     address is not proven to be the member's
     */
    public function withdraw(Site $site, int $userUid, #[\SensitiveParameter] string $email, WithdrawalSource $source): ?SubscriptionResult
    {
        return self::isActive($this->state($site, $userUid, $email, false)) === false
            ? null
            : $this->subscriptionService->withdraw(new WithdrawalRequest($site, $email, $source));
    }

    /** Subscribed or on the way. Null: Brevo did not answer. */
    public static function isActive(SubscriptionStateName $state): ?bool
    {
        return match ($state) {
            SubscriptionStateName::Subscribed, SubscriptionStateName::Pending => true,
            SubscriptionStateName::Unknown => null,
            default => false,
        };
    }

    /** femanager's own mail was answered from this address. */
    public function rememberProof(int $userUid, #[\SensitiveParameter] string $email): void
    {
        $this->users()->update(self::TABLE, ['tx_webconnewsletter_proven' => self::proofOf($email)], ['uid' => $userUid]);
    }

    public function saveBox(int $userUid, bool $isTicked): void
    {
        $this->users()->update(self::TABLE, ['tx_webconnewsletter_subscribe' => $isTicked ? 1 : 0], ['uid' => $userUid]);
    }

    private function isProven(Site $site, int $userUid, #[\SensitiveParameter] string $email): bool
    {
        if ($userUid === 0 || $email === '') {
            return false;
        }
        $proof = $this->users()->select(['tx_webconnewsletter_proven'], self::TABLE, ['uid' => $userUid])->fetchOne();

        return (is_string($proof) && hash_equals(self::proofOf($email), $proof))
            || array_any($this->records($site, $userUid, $email), static fn(ConsentRecord $record): bool => $record->confirmedAt !== null);
    }

    private function isRequested(Site $site, int $userUid, #[\SensitiveParameter] string $email): bool
    {
        return $this->records($site, $userUid, $email, ConsentState::Requested) !== [];
    }

    /**
     * @return list<ConsentRecord> what this account asked for this address
     */
    private function records(Site $site, int $userUid, #[\SensitiveParameter] string $email, ConsentState ...$states): array
    {
        return array_values(array_filter(
            $this->consentRepository->findByAddress($site->getIdentifier(), self::normalise($email), array_values($states)),
            static fn(ConsentRecord $record): bool => $userUid > 0 && $record->frontendUser === $userUid,
        ));
    }

    private function users(): Connection
    {
        return $this->connectionPool->getConnectionForTable(self::TABLE);
    }

    private static function proofOf(#[\SensitiveParameter] string $email): string
    {
        return hash('sha256', self::normalise($email));
    }

    private static function normalise(#[\SensitiveParameter] string $email): string
    {
        return mb_strtolower(trim($email));
    }
}
