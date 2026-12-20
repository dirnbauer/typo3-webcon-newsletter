<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Signup\Powermail;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Log\Writer\FileWriter;
use TYPO3\CMS\Frontend\Page\CacheHashCalculator;
use Webconsulting\WebconNewsletter\Backend\MasterData\SignupFormProviderInterface;
use Webconsulting\WebconNewsletter\Domain\Enum\SignupSource;
use Webconsulting\WebconNewsletter\Signup\Powermail\FormSeeder;
use Webconsulting\WebconNewsletter\Signup\Powermail\PowermailForms;
use Webconsulting\WebconNewsletter\Support\Cast;

final class PowermailFormTest extends PowermailTestCase
{
    private const string PENDING = self::BASE . '/_newsletter/status/pending';
    private const string LOG = 'powermail_signup_test.log';

    protected function setUp(): void
    {
        $this->configurationToUseInTestInstance['LOG']['Webconsulting']['WebconNewsletter']['Signup']['Powermail']['writerConfiguration']['warning'][FileWriter::class]['logFile']
            = 'typo3temp/var/log/' . self::LOG;
        parent::setUp();
        $this->seedWithoutCaptcha();
        @unlink($this->logFile());
    }

    #[Test]
    public function aSubmittedFormIsOneRequestWithTheTextThePersonSaw(): void
    {
        $this->brevoKnowsNobody();
        $this->http()->answer(201);

        $response = $this->sendForm();

        self::assertSame([303, self::PENDING], [$response->getStatusCode(), $response->getHeaderLine('Location')], $this->text($response));
        self::assertSame([self::CONTACT, self::DOI], $this->http()->calls());
        $rows = $this->rows();
        self::assertCount(1, $rows);
        self::assertSame(
            [SignupSource::Powermail->value, self::EMAIL, '[7]', (string)$this->pluginValue('form')],
            [$rows[0]['source'], $rows[0]['email'], $rows[0]['list_ids'], $rows[0]['source_reference']],
        );
        self::assertSame(
            "Newsletter\nYes, please send me the newsletter from Test site. I can unsubscribe at any time using the link in each email.\nNew articles and news from Test site, sent by Test site.",
            $rows[0]['consent_text'],
        );
        self::assertSame(0, $this->mails(), 'This form only collects sign-ups: Powermail keeps no copy.');
    }

    #[Test]
    public function theGermanPageSendsTheGermanTextAndLeadsToTheGermanStatus(): void
    {
        $this->brevoKnowsNobody();
        $this->http()->answer(201);

        $response = $this->sendForm(prefix: '/de');

        self::assertSame(self::BASE . '/de/_newsletter/status/pending', $response->getHeaderLine('Location'), $this->text($response));
        self::assertStringContainsString('Ja, bitte senden Sie mir', Cast::string($this->rows()[0]['consent_text']));
        self::assertSame(1, Cast::int($this->rows()[0]['sys_language_uid']));
    }

    #[Test]
    public function anAddressOnTheListGetsTheSameAnswer(): void
    {
        $this->brevoKnows([7]);

        self::assertSame(self::PENDING, $this->sendForm()->getHeaderLine('Location'));
        self::assertSame([self::CONTACT], $this->http()->calls());
    }

    #[Test]
    public function theListOfThePluginIsTheListOfTheRecord(): void
    {
        $this->changePlugin(['newsletterList' => 12]);
        $this->brevoKnowsNobody();
        $this->http()->answer(201);

        $this->sendForm();

        self::assertSame('[12]', $this->rows()[0]['list_ids']);
    }

    #[Test]
    public function withTheOptionOffPowermailWorksAsAlways(): void
    {
        $this->changePlugin(['newsletter' => 0]);

        $response = $this->sendForm();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([], $this->http()->calls());
        self::assertSame([], $this->rows());
        self::assertSame(1, $this->mails(), 'Without the sign-up the mail is stored, whatever "only collects sign-ups" says.');
    }

    #[Test]
    public function aFormWithMoreThanTheSignUpKeepsItsMail(): void
    {
        $this->changePlugin(['newsletterOnly' => 0]);
        $this->brevoKnowsNobody();
        $this->http()->answer(201);

        self::assertSame(303, $this->sendForm()->getStatusCode());
        self::assertSame(1, $this->mails());
    }

    #[Test]
    public function anUntickedBoxIsNoRequest(): void
    {
        self::assertSame(200, $this->sendForm([self::EMAIL_FIELD => self::EMAIL])->getStatusCode());

        // The box is voluntary in a contact form.
        $this->getConnectionPool()->getConnectionForTable('tx_powermail_domain_model_field')
            ->update('tx_powermail_domain_model_field', ['mandatory' => 0], ['type' => 'check']);
        $this->changePlugin(['newsletterOnly' => 0]);
        self::assertSame(200, $this->sendForm([self::EMAIL_FIELD => self::EMAIL])->getStatusCode());

        self::assertSame([], $this->http()->calls());
        self::assertSame([], $this->rows());
        self::assertSame(1, $this->mails());
    }

    #[Test]
    public function powermailsOwnOptInKeepsTheSignUpOutAndIsLoggedOnce(): void
    {
        $this->changePlugin(['optin' => 1, 'newsletterOnly' => 0]);

        self::assertSame(200, $this->sendForm()->getStatusCode());
        $mail = $this->mail();
        self::assertSame(1, Cast::int($mail['hidden']));
        $confirmed = $this->open($this->confirmLink($mail));

        self::assertSame(200, $confirmed->getStatusCode(), $this->text($confirmed));
        self::assertSame(0, Cast::int($this->mail()['hidden']), 'Powermail\'s confirmation was not reached.');
        self::assertSame([], $this->http()->calls());
        self::assertSame([], $this->rows());
        self::assertSame(1, substr_count((string)file_get_contents($this->logFile()), 'own double opt-in is on'));
    }

    #[Test]
    public function aWrongAddressIsNamedOnceAtTheField(): void
    {
        $response = $this->sendForm([self::EMAIL_FIELD => 'nobody', self::CONSENT_FIELD => '1']);
        self::assertSame(200, $response->getStatusCode());
        self::assertStringNotContainsString('Please check the e-mail address.', $this->text($response));

        // A field that accepts any text.
        $this->getConnectionPool()->getConnectionForTable('tx_powermail_domain_model_field')
            ->update('tx_powermail_domain_model_field', ['validation' => 0], ['marker' => 'email']);
        $response = $this->sendForm([self::EMAIL_FIELD => 'nobody', self::CONSENT_FIELD => '1']);
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('Please check the e-mail address.', $this->text($response));
        self::assertSame([], $this->http()->calls());
        self::assertSame([], $this->rows());
    }

    #[Test]
    public function anAddressThatBrevoRefusesLeadsBackToTheForm(): void
    {
        $this->brevoKnowsNobody();
        $this->http()->answer(400, ['code' => 'invalid_parameter', 'message' => 'Invalid email address']);

        $response = $this->sendForm();

        self::assertSame([303, self::BASE . FormSeeder::SLUG], [$response->getStatusCode(), rtrim($response->getHeaderLine('Location'), '/')]);
    }

    #[Test]
    public function theMasterDataNamesTheFormAndTheConflict(): void
    {
        $provider = $this->get(PowermailForms::class);
        self::assertInstanceOf(SignupFormProviderInterface::class, $provider);
        $forms = $provider->forms($this->site());
        self::assertCount(1, $forms, 'The translation of a plugin is no form of its own.');
        self::assertSame(['Newsletter sign-up (Brevo)', [], false], [$forms[0]['title'], $forms[0]['listIds'], $forms[0]['conflict']]);

        $this->changePlugin(['optin' => 1, 'newsletterList' => 12]);
        $forms = $provider->forms($this->site());
        self::assertSame([[12], true], [$forms[0]['listIds'], $forms[0]['conflict']]);

        $this->changePlugin(['newsletter' => 0]);
        self::assertSame([], $provider->forms($this->site()));
    }

    /**
     * @param array<string, mixed> $mail
     */
    private function confirmLink(array $mail): string
    {
        $uid = Cast::int($mail['uid']);
        $encryptionKey = Cast::string($this->configurationToUseInTestInstance['SYS']['encryptionKey'] ?? '');
        // As Powermail's HashUtility builds it, without a mail object of Extbase.
        $hash = hash('sha256', $uid . Cast::int($mail['pid']) . Cast::int($mail['form']) . 'optin' . $encryptionKey);
        $parameters = ['tx_powermail_pi1' => ['action' => 'optinConfirm', 'controller' => 'Form', 'mail' => $uid, 'hash' => $hash]];
        $cacheHash = $this->get(CacheHashCalculator::class)->generateForParameters(http_build_query(['id' => $this->pluginValue('pid'), ...$parameters]));

        return FormSeeder::SLUG . '?' . http_build_query([...$parameters, 'cHash' => $cacheHash]);
    }

    private function pluginValue(string $name): int
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('tt_content');

        return Cast::int(match ($name) {
            'form' => $this->getConnectionPool()->getConnectionForTable('tx_powermail_domain_model_form')->select(['uid'], 'tx_powermail_domain_model_form', ['sys_language_uid' => 0])->fetchOne(),
            default => $connection->select([$name], 'tt_content', ['CType' => 'powermail_pi1', 'sys_language_uid' => 0])->fetchOne(),
        });
    }

    /**
     * @return array<string, mixed> also while it is hidden
     */
    private function mail(): array
    {
        $query = $this->getConnectionPool()->getQueryBuilderForTable('tx_powermail_domain_model_mail');
        $query->getRestrictions()->removeAll();
        $row = $query->select('*')->from('tx_powermail_domain_model_mail')->executeQuery()->fetchAssociative();
        self::assertIsArray($row, 'Powermail stored no mail.');

        return $row;
    }

    private function mails(): int
    {
        return $this->getConnectionPool()->getConnectionForTable('tx_powermail_domain_model_mail')->count('*', 'tx_powermail_domain_model_mail', []);
    }

    private function logFile(): string
    {
        return $this->instancePath . '/typo3temp/var/log/' . self::LOG;
    }
}
