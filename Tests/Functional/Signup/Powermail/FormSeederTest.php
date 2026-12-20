<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Signup\Powermail;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Tester\CommandTester;
use Webconsulting\WebconNewsletter\Command\SeedPowermailFormCommand;
use Webconsulting\WebconNewsletter\Signup\Powermail\FormSeeder;
use Webconsulting\WebconNewsletter\Signup\Powermail\PluginOptions;
use Webconsulting\WebconNewsletter\Support\Cast;

final class FormSeederTest extends PowermailTestCase
{
    #[Test]
    public function theFormExistsOnceAfterTwoRuns(): void
    {
        self::assertStringContainsString('Created page', $this->seed());
        $counts = $this->counts();
        self::assertStringContainsString('nothing was changed', $this->seed());

        self::assertSame($counts, $this->counts());
        self::assertSame(['pages' => 2, 'tt_content' => 2, 'tx_powermail_domain_model_form' => 2, 'tx_powermail_domain_model_page' => 2, 'tx_powermail_domain_model_field' => 8], $counts);
    }

    #[Test]
    public function powermailsOptInAndItsMailsAreOff(): void
    {
        $this->seed();

        $plugin = $this->getConnectionPool()->getConnectionForTable('tt_content')->select(['pi_flexform'], 'tt_content', ['CType' => 'powermail_pi1'])->fetchOne();
        self::assertEquals(new PluginOptions(enabled: true, signupOnly: true), PluginOptions::fromFlexForm($plugin));
    }

    #[Test]
    public function theBoxIsNotTickedAndTheTextsFollowTheLanguage(): void
    {
        $this->seedWithoutCaptcha();

        foreach (['' => 'Yes, please send me', '/de' => 'Ja, bitte senden Sie mir'] as $prefix => $text) {
            $response = $this->open($prefix . FormSeeder::SLUG);
            self::assertStringContainsString($text, $this->text($response));
            self::assertArrayNotHasKey(self::CONSENT_FIELD, $this->form((string)$response->getBody(), self::FORM)['fields']);
        }
    }

    #[Test]
    public function aSiteWithoutTheSetGetsNoForm(): void
    {
        $this->siteSets = ['webconsulting/webcon-newsletter', 'webconsulting/newsletter-fixtures'];
        $this->writeSite(self::DRY_RUN);
        $tester = new CommandTester($this->get(SeedPowermailFormCommand::class));

        self::assertSame(1, $tester->execute(['--site' => 'test']));
        self::assertStringContainsString('webconsulting/webcon-newsletter-powermail', $tester->getDisplay());
        self::assertSame(0, $this->counts()['tx_powermail_domain_model_form']);
    }

    /**
     * @return array<string, int>
     */
    private function counts(): array
    {
        $counts = [];
        foreach (['pages' => ['slug' => FormSeeder::SLUG], 'tt_content' => ['CType' => 'powermail_pi1'], 'tx_powermail_domain_model_form' => [], 'tx_powermail_domain_model_page' => [], 'tx_powermail_domain_model_field' => []] as $table => $where) {
            $counts[$table] = Cast::int($this->getConnectionPool()->getConnectionForTable($table)->count('*', $table, $where));
        }

        return $counts;
    }
}
