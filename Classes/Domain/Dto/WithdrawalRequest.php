<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Domain\Enum\WithdrawalSource;

final readonly class WithdrawalRequest
{
    /**
     * @param list<int> $listIds empty means: the lists of the address's consent records
     */
    public function __construct(
        public Site $site,
        #[\SensitiveParameter]
        public string $email,
        public WithdrawalSource $source,
        public array $listIds = [],
    ) {}
}
