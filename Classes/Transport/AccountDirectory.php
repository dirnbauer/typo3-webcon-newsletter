<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Transport;

use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Contract\AccountDirectoryInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\DirectoryRead;

/** Placeholder of package 0, replaced by the package that owns this file. */
#[AsAlias(AccountDirectoryInterface::class)]
readonly class AccountDirectory implements AccountDirectoryInterface
{
    public function account(Site $site, bool $reload = false): DirectoryRead
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }

    public function senders(Site $site, bool $reload = false): DirectoryRead
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }

    public function domains(Site $site, bool $reload = false): DirectoryRead
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }

    public function lists(Site $site, bool $reload = false): DirectoryRead
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }

    public function segments(Site $site, bool $reload = false): DirectoryRead
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }

    public function segmentCount(Site $site, int $segmentId, bool $reload = false): DirectoryRead
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }

    public function folders(Site $site, bool $reload = false): DirectoryRead
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }

    public function forget(Site $site): void
    {
        throw new \LogicException('Not built yet.', 1766180199);
    }
}
