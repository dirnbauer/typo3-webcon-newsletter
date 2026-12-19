<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight\Check;

use Webconsulting\WebconNewsletter\Contract\AccountDirectoryInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Dto\Sender;
use Webconsulting\WebconNewsletter\Domain\Dto\SendingDomain;
use Webconsulting\WebconNewsletter\Domain\Enum\FixTarget;

/** The sender is active in Brevo, and its domain proves that Brevo may send for it (DKIM). */
readonly class SenderCheck extends AbstractCheck
{
    public function __construct(
        private AccountDirectoryInterface $directory,
    ) {}

    public function getIdentifier(): string
    {
        return 'sender';
    }

    public function getPosition(): int
    {
        return 90;
    }

    public function check(PreflightContext $context): PreflightResult
    {
        if ($context->issue->senderId === 0) {
            return $this->blocked('sender.none', FixTarget::StepRecipients);
        }
        if ($context->issue->replyTo === '') {
            return $this->blocked('sender.noReplyTo', FixTarget::StepRecipients);
        }
        if (!$context->transport->isLive()) {
            return $this->passed('dryRun');
        }
        $senders = $this->directory->senders($context->site)->value;
        $domains = $this->directory->domains($context->site)->value;
        if ($senders === null || $domains === null) {
            return $this->blocked('sender.unread', FixTarget::MasterDataBrevo);
        }
        $sender = array_find($senders, static fn(Sender $sender): bool => $sender->id === $context->issue->senderId);
        if ($sender === null || !$sender->active) {
            return $this->blocked('sender.inactive', FixTarget::StepRecipients);
        }
        $authenticated = array_any($domains, static fn(SendingDomain $domain): bool => $domain->authenticated && $domain->name === $sender->domain());

        return $authenticated ? $this->passed('sender.passed') : $this->blocked('sender.domain', FixTarget::MasterDataSender, ['domain' => $sender->domain()]);
    }
}
