<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Contract;

use Webconsulting\WebconNewsletter\Domain\Dto\AccountInfo;
use Webconsulting\WebconNewsletter\Domain\Dto\CampaignPayload;
use Webconsulting\WebconNewsletter\Domain\Dto\CampaignReference;
use Webconsulting\WebconNewsletter\Domain\Dto\CampaignStatus;
use Webconsulting\WebconNewsletter\Domain\Dto\ContactFolder;
use Webconsulting\WebconNewsletter\Domain\Dto\ContactInfo;
use Webconsulting\WebconNewsletter\Domain\Dto\DoubleOptInRequest;
use Webconsulting\WebconNewsletter\Domain\Dto\RecipientList;
use Webconsulting\WebconNewsletter\Domain\Dto\Segment;
use Webconsulting\WebconNewsletter\Domain\Dto\SegmentCount;
use Webconsulting\WebconNewsletter\Domain\Dto\Sender;
use Webconsulting\WebconNewsletter\Domain\Dto\SendingDomain;
use Webconsulting\WebconNewsletter\Domain\Dto\TestResult;
use Webconsulting\WebconNewsletter\Domain\Exception\TransportException;

/**
 * The way to Brevo, or the dry run. Every method can throw a TransportException. Modules read the
 * account through AccountDirectoryInterface, which keeps the answers for ten minutes.
 */
interface NewsletterTransportInterface
{
    /** 'dryrun' or 'brevo' */
    public function getIdentifier(): string;

    public function isLive(): bool;

    /** @throws TransportException */
    public function account(): AccountInfo;

    /**
     * @return list<Sender>
     *
     * @throws TransportException
     */
    public function senders(): array;

    /**
     * @return list<SendingDomain>
     *
     * @throws TransportException
     */
    public function domains(): array;

    /**
     * @return list<RecipientList>
     *
     * @throws TransportException
     */
    public function lists(): array;

    /**
     * @return list<Segment>
     *
     * @throws TransportException
     */
    public function segments(): array;

    /** @throws TransportException */
    public function segmentCount(int $id): SegmentCount;

    /** @throws TransportException */
    public function createCampaign(CampaignPayload $payload): CampaignReference;

    /** @throws TransportException */
    public function updateCampaign(CampaignReference $ref, CampaignPayload $payload): void;

    /**
     * @param list<string> $addresses
     *
     * @throws TransportException
     */
    public function sendTest(CampaignReference $ref, array $addresses): TestResult;

    /** The reference must name the recipients: Brevo wants them again. @throws TransportException */
    public function schedule(CampaignReference $ref, \DateTimeImmutable $at): void;

    /** @throws TransportException */
    public function cancelSchedule(CampaignReference $ref): void;

    /** @throws TransportException */
    public function status(CampaignReference $ref): CampaignStatus;

    /** @throws TransportException */
    public function findByTag(string $tag): ?CampaignReference;

    /** Asks Brevo to send the confirmation mail of a sign-up. @throws TransportException */
    public function requestDoubleOptIn(DoubleOptInRequest $request): void;

    /**
     * @param list<int> $listIds
     *
     * @throws TransportException
     */
    public function removeFromLists(#[\SensitiveParameter] string $email, array $listIds): void;

    /** Null: Brevo does not know the address. @throws TransportException */
    public function contact(#[\SensitiveParameter] string $email): ?ContactInfo;

    /**
     * @return list<ContactFolder>
     *
     * @throws TransportException
     */
    public function folders(): array;

    /** Only the button in the master data calls this. @throws TransportException */
    public function createList(string $name, int $folderId): RecipientList;
}
