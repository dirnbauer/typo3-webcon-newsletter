<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Contract;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;

/** One check before the hand-over. Implementing the interface registers the check. */
#[AutoconfigureTag('webcon_newsletter.preflight_check')]
interface PreflightCheckInterface
{
    /** Stable key, such as "unsubscribe-link". */
    public function getIdentifier(): string;

    /** Order in the list, ascending. The shipped checks use 10 to 900. */
    public function getPosition(): int;

    public function check(PreflightContext $context): PreflightResult;
}
