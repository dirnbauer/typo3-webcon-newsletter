<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Signup;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Tester\CommandTester;
use Webconsulting\WebconNewsletter\Command\SeedPowermailFormCommand;
use Webconsulting\WebconNewsletter\Domain\Enum\StatusPage;

/** Neither Powermail nor femanager is active here. */
final class WithoutFormExtensionsTest extends SignupTestCase
{
    protected array $siteSettings = self::DRY_RUN;

    #[Test]
    public function theSignUpWorksAndTheSeederSaysWhatIsMissing(): void
    {
        self::assertSame(StatusPage::Pending, $this->request()->statusPage);

        $tester = new CommandTester($this->get(SeedPowermailFormCommand::class));
        self::assertSame(1, $tester->execute(['--site' => 'test']));
        self::assertStringContainsString('Powermail is not installed.', $tester->getDisplay());
    }
}
