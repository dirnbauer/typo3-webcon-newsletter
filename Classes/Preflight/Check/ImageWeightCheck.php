<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight\Check;

use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\FixTarget;
use Webconsulting\WebconNewsletter\Preflight\MailDocument;
use Webconsulting\WebconNewsletter\Preflight\UrlProbe;
use Webconsulting\WebconNewsletter\Source\UrlBuilder;

/** Many readers open the mail on a phone. */
readonly class ImageWeightCheck extends AbstractCheck
{
    private const int LIMIT = 1024 * 1024;

    public function __construct(
        private UrlProbe $urlProbe,
    ) {}

    public function getIdentifier(): string
    {
        return 'image-weight';
    }

    public function getPosition(): int
    {
        return 160;
    }

    public function check(PreflightContext $context): PreflightResult
    {
        $bytes = 0;
        foreach ((new MailDocument($context->email->html))->images() as ['src' => $src]) {
            if (UrlBuilder::isPublic($src)) {
                $bytes += $this->urlProbe->probe($src)->length ?? 0;
            }
        }

        return $bytes > self::LIMIT
            ? $this->warned('imageWeight.warning', FixTarget::StepTexts, ['size' => (int)ceil($bytes / 1024)])
            : $this->passed('imageWeight.passed');
    }
}
