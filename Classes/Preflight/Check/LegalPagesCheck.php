<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight\Check;

use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\FixTarget;
use Webconsulting\WebconNewsletter\Preflight\UrlProbe;

/** The imprint and the privacy page the footer links to can be opened. */
readonly class LegalPagesCheck extends AbstractCheck
{
    public function __construct(
        private UrlProbe $urlProbe,
    ) {}

    public function getIdentifier(): string
    {
        return 'legal-pages';
    }

    public function getPosition(): int
    {
        return 210;
    }

    public function check(PreflightContext $context): PreflightResult
    {
        $footer = $context->document->footer;
        if ($context->masterData->legal->imprintPid === 0 || $context->masterData->legal->privacyPid === 0) {
            return $this->blocked('legalPages.notSet', FixTarget::MasterDataLegal);
        }
        if ($footer->imprintUrl === '' || $footer->privacyUrl === '') {
            return $this->blocked('legalPages.noUrl', FixTarget::MasterDataLegal);
        }
        $broken = $silent = [];
        foreach (array_filter([$footer->imprintUrl, $footer->privacyUrl, $footer->disclosureUrl]) as $url) {
            $probe = $this->urlProbe->probe($url);
            if ($probe === null) {
                $silent[] = $url;
            } elseif ($probe->status >= 400) {
                $broken[] = $url . ' (' . $probe->status . ')';
            }
        }

        return match (true) {
            $broken !== [] => $this->blocked('legalPages.blocking', FixTarget::MasterDataLegal, [], $broken),
            $silent !== [] => $this->warned('legalPages.warning', FixTarget::MasterDataLegal, [], $silent),
            default => $this->passed('legalPages.passed'),
        };
    }
}
