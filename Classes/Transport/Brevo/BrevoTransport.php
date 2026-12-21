<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Transport\Brevo;

use Webconsulting\WebconNewsletter\Contract\NewsletterTransportInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\AccountInfo;
use Webconsulting\WebconNewsletter\Domain\Dto\CampaignPayload;
use Webconsulting\WebconNewsletter\Domain\Dto\CampaignReference;
use Webconsulting\WebconNewsletter\Domain\Dto\CampaignStatistics;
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
use Webconsulting\WebconNewsletter\Domain\Enum\CampaignState;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportErrorKind;
use Webconsulting\WebconNewsletter\Domain\Exception\TransportException;
use Webconsulting\WebconNewsletter\Support\Cast;

/** The calls of plan section 8, one method each. Built by TransportFactory, and only there. */
final readonly class BrevoTransport implements NewsletterTransportInterface
{
    private const int PAGE = 50;
    private const int CAMPAIGN_PAGE = 100;
    private const int MAX_PAGES = 20;
    /** A visitor waits for these. */
    private const int VISITOR_TIMEOUT = 3;

    public function __construct(
        private BrevoClient $client,
    ) {}

    public function getIdentifier(): string
    {
        return 'brevo';
    }

    public function isLive(): bool
    {
        return true;
    }

    public function account(): AccountInfo
    {
        $data = $this->client->request('account', 'GET', '/account');
        $plans = Cast::listOfMaps($data['plan'] ?? []);
        $mailPlans = array_filter($plans, static fn(array $plan): bool => Cast::string($plan['type'] ?? '') !== 'sms');
        $plan = reset($mailPlans) ?: [];

        return new AccountInfo(
            name: Cast::string($data['companyName'] ?? '') ?: trim(Cast::string($data['firstName'] ?? '') . ' ' . Cast::string($data['lastName'] ?? '')),
            email: Cast::string($data['email'] ?? ''),
            plan: Cast::string($plan['type'] ?? ''),
            credits: isset($plan['credits']) ? Cast::int($plan['credits']) : null,
        );
    }

    public function senders(): array
    {
        return array_map(
            static fn(array $row): Sender => new Sender(Cast::int($row['id'] ?? 0), Cast::string($row['name'] ?? ''), Cast::string($row['email'] ?? ''), Cast::bool($row['active'] ?? false)),
            Cast::listOfMaps($this->client->request('senders', 'GET', '/senders')['senders'] ?? []),
        );
    }

    public function domains(): array
    {
        return array_map(
            static fn(array $row): SendingDomain => new SendingDomain(
                Cast::int($row['id'] ?? 0),
                strtolower(Cast::string($row['domain_name'] ?? $row['domain'] ?? '')),
                Cast::bool($row['authenticated'] ?? false),
                Cast::bool($row['verified'] ?? false),
            ),
            Cast::listOfMaps($this->client->request('domains', 'GET', '/senders/domains')['domains'] ?? []),
        );
    }

    public function lists(): array
    {
        return array_map(
            static fn(array $row): RecipientList => new RecipientList(Cast::int($row['id'] ?? 0), Cast::string($row['name'] ?? ''), Cast::int($row['folderId'] ?? 0), Cast::int($row['uniqueSubscribers'] ?? 0)),
            $this->pages('lists', '/contacts/lists', 'lists'),
        );
    }

    public function segments(): array
    {
        return array_map(
            static fn(array $row): Segment => new Segment(Cast::int($row['id'] ?? 0), Cast::string($row['segmentName'] ?? ''), Cast::string($row['categoryName'] ?? '')),
            $this->pages('segments', '/segments', 'segments'),
        );
    }

    public function segmentCount(int $id): SegmentCount
    {
        $data = $this->client->request('segmentCount', 'GET', '/segments/' . $id);
        $status = Cast::string($data['countStatus'] ?? '', 'unavailable') ?: 'unavailable';

        return new SegmentCount($id, $status === 'computed' ? Cast::int($data['contactCount'] ?? 0) : null, $status);
    }

    public function createCampaign(CampaignPayload $payload): CampaignReference
    {
        $id = Cast::int($this->writeDraft($payload)['id'] ?? 0);
        if ($id <= 0) {
            throw new TransportException(TransportErrorKind::UnexpectedAnswer, 'createCampaign', 201);
        }

        return new CampaignReference($id, $payload->listIds, $payload->segmentIds, $payload->exclusionListIds);
    }

    public function updateCampaign(CampaignReference $ref, CampaignPayload $payload): void
    {
        $this->writeDraft($payload, $ref);
    }

    /** @return array<string, mixed> */
    private function writeDraft(CampaignPayload $payload, ?CampaignReference $ref = null): array
    {
        $call = $ref === null ? 'createCampaign' : 'updateCampaign';
        $method = $ref === null ? 'POST' : 'PUT';
        $path = $ref === null ? '/emailCampaigns' : '/emailCampaigns/' . $ref->id;
        $body = self::campaign($payload);
        try {
            return $this->client->request($call, $method, $path, $body);
        } catch (TransportException $error) {
            // Only a definitive refusal of the tag is safe to retry. Keep the UUID
            // in the internal name so a lost response can still be reconciled.
            if ($payload->tag === '' || $error->status !== 405 || $error->brevoCode !== 'method_not_allowed'
                || $error->brevoMessage !== 'You are not allowed to avail tag option for your campaign'
            ) {
                throw $error;
            }
            unset($body['tag']);
            $body['name'] = $payload->name . self::nameSuffix($payload->tag);

            return $this->client->request($call, $method, $path, $body);
        }
    }

    private static function nameSuffix(string $tag): string
    {
        return ' [TYPO3 ' . $tag . ']';
    }

    public function sendTest(CampaignReference $ref, array $addresses): TestResult
    {
        $response = $this->client->send('sendTest', 'POST', '/emailCampaigns/' . $ref->id . '/sendTest', ['emailTo' => $addresses], accepted: [400]);
        if ($response->getStatusCode() !== 400) {
            return new TestResult(sent: $addresses);
        }
        // The addresses Brevo refuses are named beside the error, or in its "data".
        $body = Cast::map(json_decode((string)$response->getBody(), true));
        $body = [...$body, ...Cast::map($body['data'] ?? [])];
        $result = new TestResult(
            blocked: Cast::strings($body['blackListedEmails'] ?? []),
            unknown: Cast::strings($body['unexistingEmails'] ?? []),
            withoutList: Cast::strings($body['withoutListEmails'] ?? []),
        );
        if ($result->isSuccess()) {
            throw ErrorMapper::fromResponse('sendTest', $response);
        }

        return $result;
    }

    public function schedule(CampaignReference $ref, \DateTimeImmutable $at): void
    {
        $this->client->request('schedule', 'PUT', '/emailCampaigns/' . $ref->id, [
            'scheduledAt' => $at->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z'),
            'recipients' => self::recipients($ref->listIds, $ref->segmentIds, $ref->exclusionListIds),
        ]);
    }

    public function cancelSchedule(CampaignReference $ref): void
    {
        // Brevo rejects both "draft" and "cancel" for a scheduled campaign.
        $this->client->request('cancelSchedule', 'PUT', '/emailCampaigns/' . $ref->id . '/status', ['status' => 'suspended']);
    }

    public function status(CampaignReference $ref): CampaignStatus
    {
        $data = $this->client->request('status', 'GET', '/emailCampaigns/' . $ref->id, query: ['statistics' => 'globalStats', 'excludeHtmlContent' => 'true']);
        $statistics = Cast::map(Cast::map($data['statistics'] ?? [])['globalStats'] ?? []);
        $sentAt = null;
        try {
            $sentDate = Cast::string($data['sentDate'] ?? '');
            $sentAt = $sentDate === '' ? null : new \DateTimeImmutable($sentDate);
        } catch (\DateMalformedStringException) {
            // Without a date the caller takes the send date.
        }

        return new CampaignStatus(
            CampaignState::tryFrom(Cast::string($data['status'] ?? '')) ?? CampaignState::Unknown,
            $sentAt,
            $statistics === [] ? null : CampaignStatistics::fromArray($statistics),
        );
    }

    public function findByTag(string $tag): ?CampaignReference
    {
        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $rows = Cast::listOfMaps($this->client->request('findByTag', 'GET', '/emailCampaigns', query: [
                'status' => 'draft',
                'excludeHtmlContent' => 'true',
                'sort' => 'desc',
                'limit' => self::CAMPAIGN_PAGE,
                'offset' => $page * self::CAMPAIGN_PAGE,
            ])['campaigns'] ?? []);
            foreach ($rows as $row) {
                $storedTag = Cast::string($row['tag'] ?? '');
                if ($tag !== '' && ($storedTag === $tag
                    || ($storedTag === '' && str_ends_with(Cast::string($row['name'] ?? ''), self::nameSuffix($tag)))
                )) {
                    return new CampaignReference(Cast::int($row['id'] ?? 0));
                }
            }
            if (count($rows) < self::CAMPAIGN_PAGE) {
                break;
            }
        }

        return null;
    }

    public function requestDoubleOptIn(DoubleOptInRequest $request): void
    {
        $body = [
            'email' => $request->email,
            'includeListIds' => $request->listIds,
            'templateId' => $request->templateId,
            'redirectionUrl' => $request->redirectionUrl,
        ];
        if ($request->attributes !== []) {
            $body['attributes'] = $request->attributes;
        }
        if ($request->trackingConsent !== null) {
            $body['contactPixelTrackingConsent'] = $request->trackingConsent;
        }
        $this->client->request('requestDoubleOptIn', 'POST', '/contacts/doubleOptinConfirmation', $body, timeout: self::VISITOR_TIMEOUT);
    }

    public function removeFromLists(#[\SensitiveParameter] string $email, array $listIds): void
    {
        foreach ($listIds as $listId) {
            $this->client->request('removeFromLists', 'POST', '/contacts/lists/' . $listId . '/contacts/remove', ['emails' => [$email]]);
        }
    }

    public function contact(#[\SensitiveParameter] string $email): ?ContactInfo
    {
        try {
            $data = $this->client->request('contact', 'GET', '/contacts/' . rawurlencode($email), query: ['identifierType' => 'email_id'], timeout: self::VISITOR_TIMEOUT);
        } catch (TransportException $exception) {
            if ($exception->kind === TransportErrorKind::NotFound) {
                return null;
            }
            throw $exception;
        }

        return new ContactInfo(Cast::uids($data['listIds'] ?? []), Cast::bool($data['emailBlacklisted'] ?? false), Cast::uids($data['listUnsubscribed'] ?? []));
    }

    public function folders(): array
    {
        return array_map(
            static fn(array $row): ContactFolder => new ContactFolder(Cast::int($row['id'] ?? 0), Cast::string($row['name'] ?? '')),
            $this->pages('folders', '/contacts/folders', 'folders'),
        );
    }

    public function createList(string $name, int $folderId): RecipientList
    {
        $id = Cast::int($this->client->request('createList', 'POST', '/contacts/lists', ['name' => $name, 'folderId' => $folderId])['id'] ?? 0);
        if ($id <= 0) {
            throw new TransportException(TransportErrorKind::UnexpectedAnswer, 'createList', 201);
        }

        return new RecipientList($id, $name, $folderId, 0);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function pages(string $call, string $path, string $key): array
    {
        $rows = [];
        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $data = $this->client->request($call, 'GET', $path, query: ['limit' => self::PAGE, 'offset' => $page * self::PAGE]);
            $found = Cast::listOfMaps($data[$key] ?? []);
            array_push($rows, ...$found);
            if (count($found) < self::PAGE || count($rows) >= Cast::int($data['count'] ?? PHP_INT_MAX, PHP_INT_MAX)) {
                break;
            }
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private static function campaign(CampaignPayload $payload): array
    {
        $body = [
            'name' => $payload->name,
            'sender' => ['id' => $payload->senderId],
            'subject' => $payload->subject,
            'htmlContent' => $payload->htmlContent,
            'previewText' => $payload->previewText,
            'replyTo' => $payload->replyTo,
            'recipients' => self::recipients($payload->listIds, $payload->segmentIds, $payload->exclusionListIds),
            'tag' => $payload->tag,
            'mirrorActive' => $payload->mirrorActive,
            'updateFormId' => $payload->updateFormId,
        ];

        return array_filter($body, static fn(mixed $value): bool => $value !== '' && $value !== []);
    }

    /**
     * @param list<int> $listIds
     * @param list<int> $segmentIds
     * @param list<int> $exclusionListIds
     *
     * @return array<string, list<int>>
     */
    private static function recipients(array $listIds, array $segmentIds, array $exclusionListIds): array
    {
        return array_filter(
            ['listIds' => $listIds, 'segmentIds' => $segmentIds, 'exclusionListIds' => $exclusionListIds],
            static fn(array $ids): bool => $ids !== [],
        );
    }
}
