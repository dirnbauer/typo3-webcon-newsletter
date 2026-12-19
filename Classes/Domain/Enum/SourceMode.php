<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Enum;

enum SourceMode: string
{
    /** The uids are the records themselves. */
    case Fixed = 'fixed';
    /** The uids are pages whose content is collected: node pages, news folders. */
    case Container = 'container';
}
