<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup;

use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Contract\SubscriptionServiceInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\SubscriptionRequest;
use Webconsulting\WebconNewsletter\Domain\Dto\SubscriptionResult;
use Webconsulting\WebconNewsletter\Domain\Dto\SubscriptionState;
use Webconsulting\WebconNewsletter\Domain\Dto\WithdrawalRequest;

/** Placeholder of package 0, replaced by the package that owns this file. */
#[AsAlias(SubscriptionServiceInterface::class)]
readonly class SubscriptionService implements SubscriptionServiceInterface
{
    public function request(SubscriptionRequest $request): SubscriptionResult
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }

    public function withdraw(WithdrawalRequest $request): SubscriptionResult
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }

    public function state(Site $site, #[\SensitiveParameter] string $email): SubscriptionState
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }
}
