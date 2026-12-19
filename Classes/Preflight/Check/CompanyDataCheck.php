<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Preflight\Check;

use Webconsulting\WebconNewsletter\Domain\Dto\PreflightContext;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\FixTarget;
use Webconsulting\WebconNewsletter\Legal\RequiredFields;
use Webconsulting\WebconNewsletter\Preflight\DetailText;

/** The company data the chosen law profiles ask for. No legal advice: see the documentation. */
readonly class CompanyDataCheck extends AbstractCheck
{
    public function __construct(
        private DetailText $text,
    ) {}

    public function getIdentifier(): string
    {
        return 'company-data';
    }

    public function getPosition(): int
    {
        return 200;
    }

    public function check(PreflightContext $context): PreflightResult
    {
        $missing = RequiredFields::missing($context->masterData->legal->profiles, $context->masterData->company);
        if ($missing !== []) {
            $names = array_map(fn(string $field): string => $this->text->translate('webcon_newsletter.preflight:field.' . $field), $missing);

            return $this->blocked('companyData.blocking', FixTarget::MasterDataCompany, ['count' => count($missing)], $names);
        }

        return RequiredFields::mayLackRegister($context->masterData->legal->profiles, $context->masterData->company)
            ? $this->warned('companyData.register', FixTarget::MasterDataCompany)
            : $this->passed('companyData.passed');
    }
}
