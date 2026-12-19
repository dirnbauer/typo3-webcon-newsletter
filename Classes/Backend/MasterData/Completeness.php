<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend\MasterData;

use Webconsulting\WebconNewsletter\Configuration\MasterData;
use Webconsulting\WebconNewsletter\Domain\Enum\TrackingDecision;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportName;
use Webconsulting\WebconNewsletter\Legal\RequiredFields;

/**
 * What the master data still lack, and why each point matters. "required" keeps every issue from being
 * handed over, the dry run included. "live" is needed before Brevo really sends: the dry run works
 * without it.
 *
 * @phpstan-type Gap array{group: string, key: string, why: string, level: string}
 */
final class Completeness
{
    /** Why a company field is asked for. */
    private const array COMPANY_REASONS = [
        'representatives' => 'representatives',
        'mediaOwner' => 'media',
        'publisher' => 'media',
        'registerCourt' => 'register',
        'registerNumber' => 'register',
    ];

    /**
     * @param array<string, string> $languages two-letter code => name, the site's languages
     * @param bool $keyFound an API key can be read
     *
     * @return list<Gap>
     */
    public static function gaps(MasterData $data, array $languages, bool $keyFound): array
    {
        $gaps = [];
        $add = static function (bool $missing, string $group, string $key, string $why, string $level = 'required') use (&$gaps): void {
            if ($missing) {
                $gaps[] = ['group' => $group, 'key' => $key, 'why' => $why, 'level' => $level];
            }
        };
        $legal = $data->legal;

        $add($data->transport === TransportName::Brevo && !$keyFound, 'brevo', 'apiKey', 'apiKey', 'live');
        $add($data->defaultListIds === [], 'brevo', 'brevo.defaultListIds', 'defaultList');

        $add($data->senderId === 0, 'sender', 'brevo.senderId', 'sender');
        $add($data->replyTo === '', 'sender', 'brevo.replyTo', 'replyTo');

        foreach (RequiredFields::missing($legal->profiles, $data->company) as $field) {
            $add(true, 'company', 'company.' . $field, self::COMPANY_REASONS[$field] ?? 'identity');
        }

        $add($data->signup->listIds === [], 'signup', 'signup.listIds', 'signupList', 'live');
        foreach (array_keys($languages) as $code) {
            $add($data->signup->templateId($code) === 0, 'signup', 'signup.doiTemplateId.' . $code, 'template', 'live');
            $add($data->textsFor($code)->consent === '', 'signup', 'texts.' . $code . '.consent', 'consent');
        }

        $add($legal->profiles === [], 'legal', 'legal.profiles', 'profiles');
        $add($legal->imprintPid === 0, 'legal', 'legal.imprintPid', 'legalPages');
        $add($legal->privacyPid === 0, 'legal', 'legal.privacyPid', 'legalPages');
        $add($legal->tracking === TrackingDecision::Undecided, 'legal', 'legal.tracking', 'tracking');
        $add($legal->tracking === TrackingDecision::Off && $legal->trackingVerifiedDate === null, 'legal', 'legal.trackingVerifiedDate', 'trackingVerified');
        $add($legal->processingAgreementDate === null, 'legal', 'legal.processingAgreementDate', 'agreement', 'live');
        $add($legal->listUnsubscribeSeenDate === null, 'legal', 'legal.listUnsubscribeSeenDate', 'unsubscribeHeaders', 'live');

        foreach (array_keys($languages) as $code) {
            $add($data->textsFor($code)->reason === '', 'texts', 'texts.' . $code . '.reason', 'reason');
        }

        return $gaps;
    }
}
