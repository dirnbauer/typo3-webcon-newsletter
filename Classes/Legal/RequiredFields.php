<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Legal;

use Webconsulting\WebconNewsletter\Configuration\CompanyData;

/**
 * Which company data the footer needs, per law profile (plan section 11). No legal advice.
 *
 * Register court and number exist only for a registered business. They are required when the name ends
 * in a legal form that is always registered, or when one of the two is filled.
 */
final class RequiredFields
{
    /** § 5 DDG, § 5 ECG, Art. 3 (1) s UWG: who it is and how to reach them. */
    private const array ALWAYS = ['name', 'street', 'postcode', 'city', 'email'];
    private const array BY_PROFILE = [
        // § 35a GmbHG: all managing directors. A sole trader is their own representative.
        'de' => ['representatives'],
        // § 24 (3) MedienG
        'at' => ['mediaOwner', 'publisher'],
        'ch' => [],
    ];
    /** § 35a GmbHG and § 37a HGB, § 14 UGB */
    private const array REGISTER = ['registerCourt', 'registerNumber'];
    private const array REGISTER_PROFILES = [LawProfile::Germany, LawProfile::Austria];
    private const string REGISTERED_FORM = '/\b(gmbh|ges\.?\s?m\.?\s?b\.?\s?h\.?|mbh|ug|ag|se|kg|kgaa|ohg|og|eg|egen|flexco|flexkapg|e\.\s?k\.|e\.\s?kfm\.|e\.\s?kfr\.|e\.\s?u\.)(?!\w)/iu';

    /**
     * @param list<LawProfile> $profiles
     *
     * @return list<string> names of properties of CompanyData
     */
    public static function for(array $profiles, CompanyData $company = new CompanyData()): array
    {
        $fields = self::ALWAYS;
        foreach ($profiles as $profile) {
            array_push($fields, ...self::BY_PROFILE[$profile->value]);
            if (in_array($profile, self::REGISTER_PROFILES, true) && self::isRegistered($company)) {
                array_push($fields, ...self::REGISTER);
            }
        }

        return array_values(array_unique($fields));
    }

    /**
     * @param list<LawProfile> $profiles
     *
     * @return list<string>
     */
    public static function missing(array $profiles, CompanyData $company): array
    {
        $values = get_object_vars($company);

        return array_values(array_filter(self::for($profiles, $company), static fn(string $field): bool => trim($values[$field]) === ''));
    }

    /**
     * No legal form was recognised and no register data are there: right for a sole trader, wrong for a
     * company whose form is not in the list.
     *
     * @param list<LawProfile> $profiles
     */
    public static function mayLackRegister(array $profiles, CompanyData $company): bool
    {
        return array_any($profiles, static fn(LawProfile $profile): bool => in_array($profile, self::REGISTER_PROFILES, true)) && !self::isRegistered($company);
    }

    private static function isRegistered(CompanyData $company): bool
    {
        return $company->registerCourt . $company->registerNumber !== '' || preg_match(self::REGISTERED_FORM, $company->name) === 1;
    }
}
