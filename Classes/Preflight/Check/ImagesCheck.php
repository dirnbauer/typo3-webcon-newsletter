<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight\Check;

use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\FixTarget;
use Webconsulting\WebconNewsletter\Preflight\DetailText;
use Webconsulting\WebconNewsletter\Preflight\MailDocument;
use Webconsulting\WebconNewsletter\Preflight\UrlProbe;
use Webconsulting\WebconNewsletter\Source\UrlBuilder;

/** Images every mail program can show: absolute, reachable, JPEG or PNG, described in words. */
readonly class ImagesCheck extends AbstractCheck
{
    private const array TYPES = ['image/jpeg', 'image/png'];

    public function __construct(
        private UrlProbe $urlProbe,
        private DetailText $text,
    ) {}

    public function getIdentifier(): string
    {
        return 'images';
    }

    public function getPosition(): int
    {
        return 150;
    }

    public function check(PreflightContext $context): PreflightResult
    {
        $broken = $silent = [];
        $images = (new MailDocument($context->email->html))->images();
        foreach ($images as ['src' => $src, 'alt' => $alt]) {
            if (!UrlBuilder::isPublic($src)) {
                $broken[] = $src === '' ? '<img>' : mb_substr($src, 0, 200);
                continue;
            }
            if (trim($alt) === '') {
                $broken[] = $src . ': ' . $this->text->translate('webcon_newsletter.preflight:images.noAlt');
                continue;
            }
            $probe = $this->urlProbe->probe($src);
            if ($probe === null) {
                $silent[] = $src;
            } elseif ($probe->status >= 400) {
                $broken[] = $src . ' (' . $probe->status . ')';
            } elseif (!in_array($probe->contentType, self::TYPES, true)) {
                $broken[] = $src . ' (' . ($probe->contentType ?: '?') . ')';
            }
        }

        return match (true) {
            $broken !== [] => $this->blocked('images.blocking', FixTarget::StepTexts, ['count' => count($broken)], $broken),
            $silent !== [] => $this->warned('images.warning', FixTarget::StepTexts, ['count' => count($silent)], $silent),
            default => $this->passed('images.passed', ['count' => count($images)]),
        };
    }
}
