<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Signup;

use PHPUnit\Framework\Attributes\After;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Cache\CacheManager;
use Webconsulting\WebconNewsletter\Contract\SubscriptionServiceInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\SubscriptionRequest;
use Webconsulting\WebconNewsletter\Domain\Dto\SubscriptionResult;
use Webconsulting\WebconNewsletter\Domain\Enum\SignupSource;
use Webconsulting\WebconNewsletter\Domain\Model\ConsentRecord;
use Webconsulting\WebconNewsletter\Signup\ConsentRepository;
use Webconsulting\WebconNewsletter\Signup\ExpireCommand;
use Webconsulting\WebconNewsletter\Signup\RetryTask;
use Webconsulting\WebconNewsletter\Signup\TokenService;
use Webconsulting\WebconNewsletter\Tests\Functional\NewsletterTestCase;

/** A site with Brevo switched on: list 7, a template in both languages. Answers come from a list. */
abstract class SignupTestCase extends NewsletterTestCase
{
    protected const string EMAIL = 'person@example.org';
    protected const string DOI = 'POST /v3/contacts/doubleOptinConfirmation';
    protected const string CONTACT = 'GET /v3/contacts/person%40example.org';
    protected const array LIVE = [
        'newsletter' => [
            'transport' => 'brevo',
            'storagePid' => 2,
            'signup' => ['listIds' => ['7'], 'doiTemplateId' => ['en' => 3, 'de' => 4]],
        ],
    ];

    protected const array DRY_RUN = ['newsletter' => ['transport' => 'dryrun']];

    protected array $siteSettings = self::LIVE;

    protected function setUp(): void
    {
        putenv('BREVO_API_KEY=not-a-key');
        parent::setUp();
        // Limits and Brevo's answers are kept in caches that outlast a test.
        foreach (['ratelimiter', 'webcon_newsletter'] as $cache) {
            $this->get(CacheManager::class)->getCache($cache)->flush();
        }
    }

    #[After]
    protected function forgetKey(): void
    {
        putenv('BREVO_API_KEY');
    }

    /**
     * @param list<int> $listIds
     * @param array<string, string|int|float|bool> $attributes
     */
    protected function request(string $email = self::EMAIL, array $listIds = [], string $consent = 'Yes, please.', int $languageId = 0, string $client = '', array $attributes = []): SubscriptionResult
    {
        return $this->service()->request(new SubscriptionRequest(
            site: $this->site(),
            email: $email,
            source: SignupSource::Form,
            sourceReference: 'form-1',
            pageUid: 1,
            languageId: $languageId,
            consentText: $consent,
            listIds: $listIds,
            attributes: $attributes,
            clientAddress: $client,
        ));
    }

    protected function service(): SubscriptionServiceInterface
    {
        return $this->get(SubscriptionServiceInterface::class);
    }

    protected function record(int $uid): ConsentRecord
    {
        $record = $this->get(ConsentRepository::class)->find($uid);
        self::assertNotNull($record);

        return $record;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function rows(): array
    {
        return $this->getConnectionPool()->getConnectionForTable(ConsentRepository::TABLE)
            ->select(['*'], ConsentRepository::TABLE, [], [], ['uid' => 'ASC'])->fetchAllAssociative();
    }

    /**
     * @param array<string, int|string> $fields
     */
    protected function change(int $uid, array $fields): void
    {
        $this->getConnectionPool()->getConnectionForTable(ConsentRepository::TABLE)->update(ConsentRepository::TABLE, $fields, ['uid' => $uid]);
    }

    protected function token(int $uid): string
    {
        return $this->get(TokenService::class)->create($this->record($uid));
    }

    protected function retry(): void
    {
        (new CommandTester($this->get(RetryTask::class)))->execute([]);
    }

    protected function expire(): void
    {
        (new CommandTester($this->get(ExpireCommand::class)))->execute([]);
    }

    /**
     * @param list<int> $lists
     * @param list<int> $unsubscribed
     */
    protected function brevoKnows(array $lists = [], bool $blocked = false, array $unsubscribed = []): void
    {
        $this->http()->answer(200, ['listIds' => $lists, 'emailBlacklisted' => $blocked, 'listUnsubscribed' => $unsubscribed]);
    }

    protected function brevoKnowsNobody(): void
    {
        $this->http()->answer(404, ['code' => 'document_not_found', 'message' => 'Contact does not exist']);
    }
}
