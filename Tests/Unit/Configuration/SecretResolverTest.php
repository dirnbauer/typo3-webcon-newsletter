<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit\Configuration;

use Netresearch\NrVault\Security\TechnicalActorContextInterface;
use Netresearch\NrVault\Service\VaultServiceInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Configuration\MasterData;
use Webconsulting\WebconNewsletter\Configuration\Secret;
use Webconsulting\WebconNewsletter\Configuration\SecretResolver;
use Webconsulting\WebconNewsletter\Domain\Enum\SecretSource;
use Webconsulting\WebconNewsletter\Domain\Exception\NewsletterException;
use Webconsulting\WebconNewsletter\Tests\Support\CollectingLogger;

final class SecretResolverTest extends TestCase
{
    private const string KEY = 'not-a-real-key-0123456789';

    protected function tearDown(): void
    {
        putenv(SecretResolver::BREVO_ENVIRONMENT);
        unset($_ENV[SecretResolver::BREVO_ENVIRONMENT]);
        parent::tearDown();
    }

    #[Test]
    public function theVaultComesBeforeTheEnvironmentAndIsReadAsTheOwner(): void
    {
        putenv(SecretResolver::BREVO_ENVIRONMENT . '=from-the-environment');
        $vault = self::createStub(VaultServiceInterface::class);
        $vault->method('retrieve')->willReturnMap([['site:test:webcon_newsletter_brevo', self::KEY]]);
        $context = $this->createMock(TechnicalActorContextInterface::class);
        $context->expects(self::once())->method('runAs')->with(7)->willReturnCallback(static fn(int $uid, callable $read): mixed => $read());

        $resolved = (new SecretResolver(new NullLogger(), $vault, $context))->brevo(new MasterData('test', apiKeyIdentifier: 'site:test:webcon_newsletter_brevo', apiKeyOwner: 7));

        self::assertSame(SecretSource::Vault, $resolved->source);
        self::assertSame(self::KEY, $resolved->secret?->reveal());
    }

    #[Test]
    public function theEnvironmentIsUsedWithoutAnIdentifier(): void
    {
        putenv(SecretResolver::BREVO_ENVIRONMENT . '= ' . self::KEY . ' ');

        $resolved = (new SecretResolver(new NullLogger()))->brevo(new MasterData('test'));

        self::assertSame(SecretSource::Environment, $resolved->source);
        self::assertSame(self::KEY, $resolved->secret?->reveal());
    }

    #[Test]
    public function withoutVaultAndEnvironmentThereIsNothing(): void
    {
        $resolved = (new SecretResolver(new NullLogger()))->brevo(new MasterData('test'));

        self::assertSame(SecretSource::None, $resolved->source);
        self::assertFalse($resolved->isFound());
    }

    #[Test]
    public function aKeyTheVaultRefusesIsNotReplacedByAnotherOne(): void
    {
        putenv(SecretResolver::BREVO_ENVIRONMENT . '=of-another-account');
        $vault = self::createStub(VaultServiceInterface::class);
        $vault->method('retrieve')->willThrowException(new \RuntimeException('refused ' . self::KEY));
        $logger = new CollectingLogger();

        $resolved = (new SecretResolver($logger, $vault))->brevo(new MasterData('test', apiKeyIdentifier: 'anything'));

        self::assertFalse($resolved->isFound());
        self::assertSame('RuntimeException', $resolved->problem);
        self::assertStringNotContainsString(self::KEY, $logger->lines());
        self::assertNotSame('', $logger->lines());
    }

    #[Test]
    public function aFailedStoreSaysNothingAboutTheKey(): void
    {
        $vault = self::createStub(VaultServiceInterface::class);
        $vault->method('store')->willThrowException(new \RuntimeException('cannot store ' . self::KEY));
        $logger = new CollectingLogger();

        try {
            (new SecretResolver($logger, $vault))->storeBrevo(new Site('test', 1, []), self::KEY, 3);
            self::fail('An exception was expected.');
        } catch (NewsletterException $exception) {
            self::assertStringNotContainsString(self::KEY, (string)$exception);
            self::assertStringNotContainsString(self::KEY, $logger->lines());
        }
    }

    #[Test]
    public function storingReturnsTheSettingsToSaveAndNotTheKey(): void
    {
        $vault = $this->createMock(VaultServiceInterface::class);
        $vault->expects(self::once())->method('store')->with('site:test:webcon_newsletter_brevo', self::KEY);

        $settings = (new SecretResolver(new NullLogger(), $vault))->storeBrevo(new Site('test', 1, []), self::KEY, 3);

        self::assertSame(['newsletter.brevo.apiKeyIdentifier' => 'site:test:webcon_newsletter_brevo', 'newsletter.brevo.apiKeyOwner' => 3], $settings);
    }

    #[Test]
    public function aSecretDoesNotShowItself(): void
    {
        $secret = new Secret(self::KEY);

        self::assertStringNotContainsString(self::KEY, print_r($secret, true));
        self::assertStringNotContainsString(self::KEY, (string)json_encode($secret));
        $this->expectException(\LogicException::class);
        serialize($secret);
    }
}
