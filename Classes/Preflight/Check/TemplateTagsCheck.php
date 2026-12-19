<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight\Check;

use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\FixTarget;

/** Brevo evaluates {{ }} and {% %}. Only the tags of the header and the footer may be there. */
readonly class TemplateTagsCheck extends AbstractCheck
{
    private const array ALLOWED = ['unsubscribe', 'mirror'];

    public function getIdentifier(): string
    {
        return 'template-tags';
    }

    public function getPosition(): int
    {
        return 130;
    }

    public function check(PreflightContext $context): PreflightResult
    {
        $details = [];
        foreach ([$context->issue->subject, $context->document->preheader, $context->email->html, $context->email->text] as $text) {
            $rest = (string)preg_replace('/\{\{\s*(?:' . implode('|', self::ALLOWED) . ')\s*\}\}/', '', $text);
            preg_match_all('/\{[{%].{0,40}/su', $rest, $found);
            array_push($details, ...$found[0]);
        }
        $details = array_values(array_unique($details));

        return $details === [] ? $this->passed('templateTags.passed') : $this->blocked('templateTags.blocking', FixTarget::StepTexts, ['count' => count($details)], $details);
    }
}
