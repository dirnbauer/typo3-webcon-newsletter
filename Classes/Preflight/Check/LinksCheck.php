<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight\Check;

use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\FixTarget;
use Webconsulting\WebconNewsletter\Preflight\MailDocument;
use Webconsulting\WebconNewsletter\Preflight\UrlProbe;
use Webconsulting\WebconNewsletter\Source\UrlBuilder;

/** Every link leads somewhere. An address that does not answer in time is a warning, not a verdict. */
readonly class LinksCheck extends AbstractCheck
{
    public function __construct(
        private UrlProbe $urlProbe,
    ) {}

    public function getIdentifier(): string
    {
        return 'links';
    }

    public function getPosition(): int
    {
        return 140;
    }

    public function check(PreflightContext $context): PreflightResult
    {
        $broken = $silent = [];
        $links = (new MailDocument($context->email->html))->links();
        foreach ($links as $url) {
            if (!UrlBuilder::isPublic($url)) {
                $broken[] = $url;
                continue;
            }
            $probe = $this->urlProbe->probe($url);
            if ($probe === null) {
                $silent[] = $url;
            } elseif ($probe->status >= 400) {
                $broken[] = $url . ' (' . $probe->status . ')';
            }
        }

        return match (true) {
            $broken !== [] => $this->blocked('links.blocking', FixTarget::StepContent, ['count' => count($broken)], $broken),
            $silent !== [] => $this->warned('links.warning', FixTarget::StepContent, ['count' => count($silent)], $silent),
            default => $this->passed('links.passed', ['count' => count($links)]),
        };
    }
}
