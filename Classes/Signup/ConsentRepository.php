<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use Webconsulting\WebconNewsletter\Domain\Enum\ConsentState;
use Webconsulting\WebconNewsletter\Domain\Enum\DeliveryState;
use Webconsulting\WebconNewsletter\Domain\Model\ConsentRecord;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * Reads and writes the consent records. A change names the states it may start from, so two requests
 * at the same time cannot overwrite each other's result.
 */
readonly class ConsentRepository
{
    public const string TABLE = 'tx_webconnewsletter_consent';

    /** Records that stand for a subscription, or for one on its way. */
    private const array ACTIVE = [ConsentState::Requested, ConsentState::Confirmed];

    public function __construct(
        private ConnectionPool $connectionPool,
    ) {}

    /**
     * @param array<string, mixed> $fields
     */
    public function create(array $fields): ConsentRecord
    {
        $connection = $this->connection();
        $connection->insert(self::TABLE, ['crdate' => time(), 'tstamp' => time(), ...self::toRow($fields)]);
        $uid = (int)$connection->lastInsertId();

        return $this->find($uid) ?? throw new \RuntimeException('The consent record was not stored.', 1766185001);
    }

    /** A second record with the same proof, for the lists that take another way from now on. */
    public function split(ConsentRecord $record, int ...$listIds): ConsentRecord
    {
        $row = $this->connection()->select(['*'], self::TABLE, ['uid' => $record->uid])->fetchAssociative();
        $row = is_array($row) ? Cast::map($row) : [];
        unset($row['uid']);

        return $this->create([...$row, 'list_ids' => array_values($listIds), 'confirm_token_hash' => '', 'attributes' => null]);
    }

    /**
     * The contact attributes go as soon as the record no longer waits for Brevo, whoever changes it.
     *
     * @param array<string, mixed> $fields
     * @param list<ConsentState> $from empty: whatever the state is
     *
     * @return bool false when the record was in another state by then
     */
    public function update(int $uid, array $fields, array $from = []): bool
    {
        if (self::endsTheWait($fields)) {
            $fields['attributes'] = null;
        }
        $query = $this->query();
        $query->update(self::TABLE)->where($query->expr()->eq('uid', $query->createNamedParameter($uid, Connection::PARAM_INT)));
        if ($from !== []) {
            $query->andWhere($query->expr()->in('state', self::values($query, $from)));
        }
        foreach (self::toRow(['tstamp' => time(), ...$fields]) as $column => $value) {
            $query->set($column, is_array($value) ? json_encode($value, JSON_THROW_ON_ERROR) : $value);
        }

        return $query->executeStatement() > 0;
    }

    public function delete(int $uid): void
    {
        $this->connection()->delete(self::TABLE, ['uid' => $uid]);
    }

    public function find(int $uid): ?ConsentRecord
    {
        $row = $this->connection()->select(['*'], self::TABLE, ['uid' => $uid])->fetchAssociative();

        return is_array($row) ? ConsentRecord::fromRow(Cast::map($row)) : null;
    }

    /**
     * @param list<ConsentState> $states empty: all
     *
     * @return list<ConsentRecord> oldest first
     */
    public function findByAddress(string $siteIdentifier, #[\SensitiveParameter] string $email, array $states = []): array
    {
        if ($email === '') {
            return [];
        }
        $query = $this->query();
        $query->where(
            $query->expr()->eq('site_identifier', $query->createNamedParameter($siteIdentifier)),
            $query->expr()->eq('email', $query->createNamedParameter($email)),
        );
        if ($states !== []) {
            $query->andWhere($query->expr()->in('state', self::values($query, $states)));
        }

        return $this->fetch($query);
    }

    /**
     * @return list<ConsentRecord> subscribed or on the way, oldest first
     */
    public function findActive(string $siteIdentifier, #[\SensitiveParameter] string $email): array
    {
        return $this->findByAddress($siteIdentifier, $email, self::ACTIVE);
    }

    /**
     * @return list<ConsentRecord> requests and withdrawals that wait for their next attempt
     */
    public function findDue(int $now, int $limit = 100): array
    {
        $query = $this->query();
        $query->where(
            $query->expr()->eq('delivery', $query->createNamedParameter(DeliveryState::Queued->value)),
            $query->expr()->lte('next_attempt_at', $query->createNamedParameter($now, Connection::PARAM_INT)),
            $query->expr()->in('state', self::values($query, [ConsentState::Requested, ConsentState::Withdrawn])),
        )->setMaxResults($limit);

        return $this->fetch($query);
    }

    /**
     * @return list<ConsentRecord> confirmed, but Brevo did not show the contact in the list yet
     */
    public function findUnverified(int $now, int $limit = 100): array
    {
        $query = $this->query();
        $query->where(
            $query->expr()->eq('state', $query->createNamedParameter(ConsentState::Confirmed->value)),
            $query->expr()->eq('verified_at', 0),
            $query->expr()->gt('next_attempt_at', 0),
            $query->expr()->lte('next_attempt_at', $query->createNamedParameter($now, Connection::PARAM_INT)),
        )->setMaxResults($limit);

        return $this->fetch($query);
    }

    /**
     * @return list<ConsentRecord> never confirmed, and requested before the given moment
     */
    public function findUnconfirmed(string $siteIdentifier, int $before): array
    {
        $query = $this->query();
        $query->where(
            $query->expr()->eq('site_identifier', $query->createNamedParameter($siteIdentifier)),
            $query->expr()->in('state', self::values($query, [ConsentState::Requested, ConsentState::Suppressed, ConsentState::Failed])),
            $query->expr()->lt('requested_at', $query->createNamedParameter($before, Connection::PARAM_INT)),
            $query->expr()->neq('email', $query->createNamedParameter('')),
        );

        return $this->fetch($query);
    }

    /**
     * What the sign-up list of the master data shows: waiting, failed and suppressed requests, and
     * confirmed ones that Brevo does not show.
     *
     * @return list<ConsentRecord> newest first
     */
    public function findOpen(string $siteIdentifier, int $limit = 100): array
    {
        $query = $this->query();
        $query->where(
            $query->expr()->eq('site_identifier', $query->createNamedParameter($siteIdentifier)),
            $query->expr()->or(
                $query->expr()->in('delivery', self::values($query, [DeliveryState::Queued, DeliveryState::GaveUp])),
                $query->expr()->in('state', self::values($query, [ConsentState::Failed, ConsentState::Suppressed])),
                $query->expr()->and(
                    $query->expr()->eq('state', $query->createNamedParameter(ConsentState::Confirmed->value)),
                    $query->expr()->eq('verified_at', 0),
                ),
            ),
        )->orderBy('uid', 'DESC')->setMaxResults($limit);

        return $this->fetch($query);
    }

    /**
     * @return list<string> every site that has records, also one that no longer exists
     */
    public function siteIdentifiers(): array
    {
        $query = $this->query();

        return Cast::strings($query->select('site_identifier')->distinct()->from(self::TABLE)->executeQuery()->fetchFirstColumn());
    }

    /** Only one process sends a waiting record. False: another one has taken it. */
    public function claim(ConsentRecord $record, int $until): bool
    {
        $query = $this->query();

        return $query->update(self::TABLE)
            ->set('next_attempt_at', $until)
            ->where(
                $query->expr()->eq('uid', $query->createNamedParameter($record->uid, Connection::PARAM_INT)),
                $query->expr()->eq('next_attempt_at', $query->createNamedParameter($record->nextAttemptAt?->getTimestamp() ?? 0, Connection::PARAM_INT)),
            )
            ->executeStatement() > 0;
    }

    public function countQueued(string $siteIdentifier): int
    {
        return $this->connection()->count('uid', self::TABLE, ['site_identifier' => $siteIdentifier, 'delivery' => DeliveryState::Queued->value]);
    }

    /** Failed requests, and withdrawals that did not reach Brevo. */
    public function countFailed(string $siteIdentifier): int
    {
        $query = $this->query();

        return Cast::int($query->count('uid')->from(self::TABLE)->where(
            $query->expr()->eq('site_identifier', $query->createNamedParameter($siteIdentifier)),
            $query->expr()->or(
                $query->expr()->eq('state', $query->createNamedParameter(ConsentState::Failed->value)),
                $query->expr()->eq('delivery', $query->createNamedParameter(DeliveryState::GaveUp->value)),
            ),
        )->executeQuery()->fetchOne());
    }

    /** When Brevo took the last request. */
    public function lastAcceptedAt(string $siteIdentifier): ?\DateTimeImmutable
    {
        $query = $this->query();

        return Cast::time($query->selectLiteral('MAX(requested_at)')->from(self::TABLE)->where(
            $query->expr()->eq('site_identifier', $query->createNamedParameter($siteIdentifier)),
            $query->expr()->eq('delivery', $query->createNamedParameter(DeliveryState::Sent->value)),
            $query->expr()->gt('requested_at', 0),
        )->executeQuery()->fetchOne());
    }

    /**
     * The lists of a record that a later, still valid sign-up of the same address asks for again.
     *
     * @return list<int>
     */
    public function listsAskedForAgain(ConsentRecord $record): array
    {
        $lists = [];
        foreach ($this->findActive($record->siteIdentifier, $record->email) as $other) {
            if ($other->uid > $record->uid) {
                $lists = [...$lists, ...$other->listIds];
            }
        }

        return array_values(array_unique(array_intersect($record->listIds, $lists)));
    }

    /**
     * @return list<ConsentRecord>
     */
    private function fetch(QueryBuilder $query): array
    {
        $query->select('*')->from(self::TABLE);
        if ($query->getOrderBy() === []) {
            $query->orderBy('uid', 'ASC');
        }

        return array_map(static fn(array $row): ConsentRecord => ConsentRecord::fromRow(Cast::map($row)), $query->executeQuery()->fetchAllAssociative());
    }

    /**
     * @param list<ConsentState|DeliveryState> $cases
     */
    private static function values(QueryBuilder $query, array $cases): string
    {
        return implode(',', array_map(static fn(ConsentState|DeliveryState $case): string => $query->createNamedParameter($case->value), $cases));
    }

    /**
     * @param array<string, mixed> $fields
     */
    private static function endsTheWait(array $fields): bool
    {
        return in_array($fields['delivery'] ?? null, [DeliveryState::Sent, DeliveryState::None], true)
            || in_array($fields['state'] ?? null, [ConsentState::Confirmed, ConsentState::Withdrawn, ConsentState::Expired, ConsentState::Suppressed], true)
            || ($fields['email'] ?? null) === '';
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    private static function toRow(array $fields): array
    {
        return array_map(static fn(mixed $value): mixed => $value instanceof \BackedEnum ? $value->value : $value, $fields);
    }

    private function query(): QueryBuilder
    {
        $query = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $query->getRestrictions()->removeAll();

        return $query;
    }

    private function connection(): Connection
    {
        return $this->connectionPool->getConnectionForTable(self::TABLE);
    }
}
