<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit\Legal;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconNewsletter\Configuration\CompanyData;
use Webconsulting\WebconNewsletter\Legal\LawProfile;
use Webconsulting\WebconNewsletter\Legal\RequiredFields;

final class RequiredFieldsTest extends TestCase
{
    private const array ALWAYS = ['name', 'street', 'postcode', 'city', 'email'];

    /**
     * @return iterable<string, array{list<LawProfile>, string, list<string>}>
     */
    public static function profiles(): iterable
    {
        yield 'Switzerland' => [[LawProfile::Switzerland], 'Example GmbH', []];
        yield 'Germany' => [[LawProfile::Germany], 'Example GmbH', ['representatives', 'registerCourt', 'registerNumber']];
        yield 'Austria' => [[LawProfile::Austria], 'Example GmbH', ['mediaOwner', 'publisher', 'registerCourt', 'registerNumber']];
        yield 'all three' => [LawProfile::cases(), 'Example GmbH', ['representatives', 'registerCourt', 'registerNumber', 'mediaOwner', 'publisher']];
        yield 'a sole trader in Germany' => [[LawProfile::Germany], 'Ada Example', ['representatives']];
        yield 'a registered one in Austria' => [[LawProfile::Austria], 'Ada Example e.U.', ['mediaOwner', 'publisher', 'registerCourt', 'registerNumber']];
        yield 'no legal form inside a word' => [[LawProfile::Germany], 'Agape Kgoods', ['representatives']];
    }

    /**
     * @param list<LawProfile> $profiles
     * @param list<string> $fields
     */
    #[Test]
    #[DataProvider('profiles')]
    public function theUnionOfTheChosenProfilesIsRequired(array $profiles, string $name, array $fields): void
    {
        self::assertSame([...self::ALWAYS, ...$fields], RequiredFields::for($profiles, new CompanyData(name: $name)));
    }

    #[Test]
    public function oneRegisterFieldAsksForTheOther(): void
    {
        $company = new CompanyData('Ada Example', 'Street 1', '1010', 'Vienna', registerNumber: 'FN 1a', representatives: 'Ada', email: 'a@example.org');

        self::assertSame(['registerCourt'], RequiredFields::missing([LawProfile::Germany], $company));
        self::assertFalse(RequiredFields::mayLackRegister([LawProfile::Germany], $company));
        self::assertTrue(RequiredFields::mayLackRegister([LawProfile::Germany], new CompanyData('Ada Example')));
        self::assertFalse(RequiredFields::mayLackRegister([LawProfile::Switzerland], new CompanyData('Ada Example')));
    }
}
