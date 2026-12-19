<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

final readonly class AccountInfo
{
    /**
     * @param string $plan type of the plan as Brevo names it
     * @param int|null $credits null when the plan has no limit or Brevo does not say
     * @param bool $fictional true in the dry run
     */
    public function __construct(
        public string $name,
        public string $email,
        public string $plan,
        public ?int $credits,
        public bool $fictional = false,
    ) {}
}
