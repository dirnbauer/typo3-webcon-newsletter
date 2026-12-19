<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

use Webconsulting\WebconNewsletter\Domain\Exception\TransportException;

/**
 * Something read from the Brevo account, with its age. When Brevo did not answer, "value" holds the
 * last known value (or null) and "error" says why.
 *
 * @template-covariant T
 */
final readonly class DirectoryRead
{
    /**
     * @param T|null $value
     * @param \DateTimeImmutable|null $readAt when Brevo gave this value
     * @param int $retryAfter seconds to wait before asking again, 0 when there is nothing to wait for
     */
    public function __construct(
        public mixed $value,
        public ?\DateTimeImmutable $readAt,
        public ?TransportException $error = null,
        public int $retryAfter = 0,
    ) {}
}
