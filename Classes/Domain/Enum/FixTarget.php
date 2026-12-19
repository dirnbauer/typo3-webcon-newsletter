<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Enum;

/** The place where an editor fixes what a check found. The modules turn it into a link. */
enum FixTarget: string
{
    case None = '';
    case StepIssue = 'step:1';
    case StepContent = 'step:2';
    case StepTexts = 'step:3';
    case StepRecipients = 'step:4';
    case StepDesign = 'step:5';
    case StepChecks = 'step:6';
    case StepApproval = 'step:7';
    case MasterDataBrevo = 'masterdata:brevo';
    case MasterDataSender = 'masterdata:sender';
    case MasterDataCompany = 'masterdata:company';
    case MasterDataSignup = 'masterdata:signup';
    case MasterDataLegal = 'masterdata:legal';
    case MasterDataDesign = 'masterdata:design';
    case MasterDataTexts = 'masterdata:texts';
    case SiteConfiguration = 'site';

    /** The wizard step (1 to 7), or null. */
    public function step(): ?int
    {
        return str_starts_with($this->value, 'step:') ? (int)substr($this->value, 5) : null;
    }

    /** The group of the master data form, or null. */
    public function masterDataGroup(): ?string
    {
        return str_starts_with($this->value, 'masterdata:') ? substr($this->value, 11) : null;
    }
}
