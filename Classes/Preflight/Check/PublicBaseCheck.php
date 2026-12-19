<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight\Check;

use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\FixTarget;

/** Links of a development system lead nowhere for a recipient. */
readonly class PublicBaseCheck extends AbstractCheck
{
    /** Endings that no public name server answers for (RFC 2606, RFC 6762), and those of DDEV. */
    private const array LOCAL = ['.localhost', '.local', '.test', '.example', '.invalid', '.internal', '.lan', '.home.arpa', '.ddev.site', '.ddev.local'];

    public function getIdentifier(): string
    {
        return 'public-base';
    }

    public function getPosition(): int
    {
        return 250;
    }

    public function check(PreflightContext $context): PreflightResult
    {
        if (!$context->transport->isLive()) {
            return $this->passed('dryRun');
        }
        $base = $context->document->language->getBase();
        $host = strtolower(trim($base->getHost() !== '' ? $base->getHost() : $context->site->getBase()->getHost(), '[]'));

        return self::isPublicHost($host)
            ? $this->passed('publicBase.passed')
            : $this->blocked('publicBase.blocking', FixTarget::SiteConfiguration, ['host' => $host]);
    }

    private static function isPublicHost(string $host): bool
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        return str_contains($host, '.') && !array_any(self::LOCAL, static fn(string $ending): bool => str_ends_with($host, $ending));
    }
}
