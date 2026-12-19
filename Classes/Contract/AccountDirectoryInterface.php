<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Contract;

use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Domain\Dto\AccountInfo;
use Webconsulting\WebconNewsletter\Domain\Dto\ContactFolder;
use Webconsulting\WebconNewsletter\Domain\Dto\DirectoryRead;
use Webconsulting\WebconNewsletter\Domain\Dto\RecipientList;
use Webconsulting\WebconNewsletter\Domain\Dto\Segment;
use Webconsulting\WebconNewsletter\Domain\Dto\SegmentCount;
use Webconsulting\WebconNewsletter\Domain\Dto\Sender;
use Webconsulting\WebconNewsletter\Domain\Dto\SendingDomain;

/**
 * What a Brevo account holds, for selects and lists. Answers are kept for ten minutes; "$reload"
 * asks again. Never throws: a failed read returns the last known value together with the error.
 */
interface AccountDirectoryInterface
{
    /**
     * @return DirectoryRead<AccountInfo>
     */
    public function account(Site $site, bool $reload = false): DirectoryRead;

    /**
     * @return DirectoryRead<list<Sender>>
     */
    public function senders(Site $site, bool $reload = false): DirectoryRead;

    /**
     * @return DirectoryRead<list<SendingDomain>>
     */
    public function domains(Site $site, bool $reload = false): DirectoryRead;

    /**
     * @return DirectoryRead<list<RecipientList>>
     */
    public function lists(Site $site, bool $reload = false): DirectoryRead;

    /**
     * @return DirectoryRead<list<Segment>>
     */
    public function segments(Site $site, bool $reload = false): DirectoryRead;

    /**
     * @return DirectoryRead<SegmentCount>
     */
    public function segmentCount(Site $site, int $segmentId, bool $reload = false): DirectoryRead;

    /**
     * @return DirectoryRead<list<ContactFolder>>
     */
    public function folders(Site $site, bool $reload = false): DirectoryRead;

    /** Forget everything read for a site: after a new key, a new transport or a new list. */
    public function forget(Site $site): void;
}
