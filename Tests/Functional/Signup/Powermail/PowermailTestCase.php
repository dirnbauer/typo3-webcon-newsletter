<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Signup\Powermail;

use In2code\Powermail\Domain\Model\Form;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Webconsulting\WebconNewsletter\Command\SeedPowermailFormCommand;
use Webconsulting\WebconNewsletter\Signup\Powermail\FormSeeder;
use Webconsulting\WebconNewsletter\Support\Cast;
use Webconsulting\WebconNewsletter\Tests\Functional\Signup\FormTestCase;

/** The seeded form on a page. Its plugin is changed by the tests. */
abstract class PowermailTestCase extends FormTestCase
{
    protected const string EMAIL_FIELD = 'tx_powermail_pi1[field][email]';
    protected const string CONSENT_FIELD = 'tx_powermail_pi1[field][newsletter][]';

    protected const string FORM = 'contains(@class, "powermail_form")';

    protected array $coreExtensionsToLoad = ['extbase', 'fluid', 'frontend', 'workspaces', 'filelist', 'fluid_styled_content'];

    protected array $testExtensionsToLoad = [
        'in2code/powermail',
        __DIR__ . '/../../../..',
        __DIR__ . '/../../Fixtures/Extensions/newsletter_fixtures',
        self::PAGE_FIXTURE,
    ];

    protected array $siteSets = ['webconsulting/signup-page', 'webconsulting/webcon-newsletter-powermail', 'webconsulting/newsletter-fixtures'];

    public static function setUpBeforeClass(): void
    {
        if (!class_exists(Form::class)) {
            self::markTestSkipped('Powermail is not installed.');
        }
        parent::setUpBeforeClass();
    }

    protected function seed(): string
    {
        $tester = new CommandTester($this->get(SeedPowermailFormCommand::class));
        self::assertSame(0, $tester->execute(['--site' => 'test']), $tester->getDisplay());

        return $tester->getDisplay();
    }

    /** The captcha of Powermail needs a picture and a session. It is not what these tests are about. */
    protected function seedWithoutCaptcha(): void
    {
        $this->seed();
        $this->getConnectionPool()->getConnectionForTable('tx_powermail_domain_model_field')
            ->update('tx_powermail_domain_model_field', ['deleted' => 1], ['type' => 'captcha']);
    }

    /**
     * @param array<string, int|string> $options of the first tab of the plugin
     */
    protected function changePlugin(array $options): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('tt_content');
        foreach ($connection->select(['uid', 'pi_flexform'], 'tt_content', ['CType' => 'powermail_pi1'])->fetchAllAssociative() as $row) {
            $xml = new \SimpleXMLElement(Cast::string($row['pi_flexform']));
            foreach ($options as $name => $value) {
                $field = $xml->xpath(sprintf('//field[@index="settings.flexform.main.%s"]/value', $name))[0] ?? self::fail('No option ' . $name);
                $field[0] = (string)$value;
            }
            $connection->update('tt_content', ['pi_flexform' => (string)$xml->asXML()], ['uid' => $row['uid']]);
        }
    }

    /**
     * @param array<string, string|null> $values
     */
    protected function sendForm(array $values = [self::EMAIL_FIELD => self::EMAIL, self::CONSENT_FIELD => '1'], string $prefix = ''): ResponseInterface
    {
        return $this->submit($prefix . FormSeeder::SLUG, self::FORM, $values);
    }
}
