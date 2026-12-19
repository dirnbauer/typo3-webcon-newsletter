<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Model;

use Webconsulting\WebconNewsletter\Domain\Enum\LogAction;
use Webconsulting\WebconNewsletter\Support\Cast;

final readonly class LogEntry
{
    /**
     * @param int $user uid in be_users, 0 for a command
     * @param array<string, mixed> $detail
     */
    public function __construct(
        public int $uid,
        public int $issue,
        public \DateTimeImmutable $createdAt,
        public int $user,
        public LogAction $action,
        public array $detail,
    ) {}

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            uid: Cast::int($row['uid'] ?? 0),
            issue: Cast::int($row['issue'] ?? 0),
            createdAt: Cast::time($row['crdate'] ?? 0) ?? new \DateTimeImmutable('@0'),
            user: Cast::int($row['be_user'] ?? 0),
            action: LogAction::tryFrom(Cast::string($row['action'] ?? '')) ?? LogAction::StateChanged,
            detail: Cast::map(Cast::json($row['detail'] ?? null)),
        );
    }
}
