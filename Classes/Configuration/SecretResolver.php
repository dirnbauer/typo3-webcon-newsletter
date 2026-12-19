<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Configuration;

use Netresearch\NrVault\Security\TechnicalActorContextInterface;
use Netresearch\NrVault\Service\VaultServiceInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Domain\Enum\SecretSource;
use Webconsulting\WebconNewsletter\Domain\Exception\NewsletterException;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * Finds and stores the API keys: nr-vault first, then the environment, then nothing.
 *
 * A vault secret is read in the name of the backend user who stored it ("apiKeyOwner"). An editor
 * who hands over an issue, the scheduler and a visitor's sign-up have no right to the secret
 * themselves, and the secret does not have to be opened for the frontend.
 */
readonly class SecretResolver
{
    public const string BREVO_ENVIRONMENT = 'BREVO_API_KEY';
    public const string CLIENT_TEST_ENVIRONMENT = 'NEWSLETTER_CLIENTTEST_API_KEY';

    public function __construct(
        private LoggerInterface $logger,
        private ?VaultServiceInterface $vault = null,
        private ?TechnicalActorContextInterface $actorContext = null,
    ) {}

    public function isVaultAvailable(): bool
    {
        return $this->vault !== null;
    }

    public function brevo(MasterData $masterData): ResolvedSecret
    {
        return $this->resolve($masterData->apiKeyIdentifier, $masterData->apiKeyOwner, self::BREVO_ENVIRONMENT);
    }

    public function clientTest(MasterData $masterData): ResolvedSecret
    {
        return $this->resolve($masterData->clientTest->apiKeyIdentifier, $masterData->clientTest->apiKeyOwner, self::CLIENT_TEST_ENVIRONMENT);
    }

    /** When the key was stored or replaced, for "stored on <date>". Null when it is not in the vault. */
    public function brevoStoredAt(MasterData $masterData): ?\DateTimeImmutable
    {
        return $this->vaultStoredAt($masterData->apiKeyIdentifier, $masterData->apiKeyOwner);
    }

    public function clientTestStoredAt(MasterData $masterData): ?\DateTimeImmutable
    {
        return $this->vaultStoredAt($masterData->clientTest->apiKeyIdentifier, $masterData->clientTest->apiKeyOwner);
    }

    /**
     * Stores the Brevo key and returns the settings to save (SettingsFile::write()): the identifier
     * and the owner, never the key.
     *
     * @param positive-int $user uid of the backend user who stores it
     *
     * @return array<string, int|string>
     */
    public function storeBrevo(Site $site, #[\SensitiveParameter] string $key, int $user): array
    {
        return $this->store($site, 'webcon_newsletter_brevo', $key, $user, 'newsletter.brevo.', 'Brevo API key of the newsletter');
    }

    /**
     * @param positive-int $user
     *
     * @return array<string, int|string>
     */
    public function storeClientTest(Site $site, #[\SensitiveParameter] string $key, int $user): array
    {
        return $this->store($site, 'webcon_newsletter_clienttest', $key, $user, 'newsletter.clientTest.', 'API key of the newsletter testing service');
    }

    /**
     * @param positive-int $user
     *
     * @return array<string, int|string>
     */
    private function store(Site $site, string $name, #[\SensitiveParameter] string $key, int $user, string $prefix, string $description): array
    {
        if ($this->vault === null) {
            throw new NewsletterException('nr-vault is not installed.', 1766180111, 'webcon_newsletter.domain:error.vaultMissing');
        }
        // nr-vault's own form for a secret of one site. Slashes are not allowed in an identifier.
        $identifier = 'site:' . $site->getIdentifier() . ':' . $name;
        try {
            $this->vault->store($identifier, trim($key), ['owner' => $user, 'description' => $description]);
        } catch (\Throwable $exception) {
            $this->logger->error('The vault did not store the key "{identifier}": {reason}', ['identifier' => $identifier, 'reason' => $exception::class]);

            // Without the previous exception: its trace could hold the key.
            throw new NewsletterException('The vault did not store the key: ' . $exception::class, 1766180112, 'webcon_newsletter.domain:error.vault');
        }

        return [$prefix . 'apiKeyIdentifier' => $identifier, $prefix . 'apiKeyOwner' => $user];
    }

    private function resolve(string $identifier, int $owner, string $environment): ResolvedSecret
    {
        if ($identifier !== '') {
            return $this->fromVault($identifier, $owner);
        }
        $value = $_ENV[$environment] ?? getenv($environment);
        $value = is_string($value) ? trim($value) : '';

        return $value === ''
            ? new ResolvedSecret(SecretSource::None)
            : new ResolvedSecret(SecretSource::Environment, new Secret($value));
    }

    private function fromVault(string $identifier, int $owner): ResolvedSecret
    {
        if ($this->vault === null) {
            return new ResolvedSecret(SecretSource::None, problem: 'VaultMissing');
        }
        $vault = $this->vault;
        try {
            $value = $this->asOwner($owner, static fn(): ?string => $vault->retrieve($identifier));
        } catch (\Throwable $exception) {
            $problem = substr((string)strrchr('\\' . $exception::class, '\\'), 1);
            $this->logger->error('The vault did not give out the key "{identifier}": {reason}', ['identifier' => $identifier, 'reason' => $problem]);

            return new ResolvedSecret(SecretSource::None, problem: $problem);
        }
        if ($value === null || trim($value) === '') {
            return new ResolvedSecret(SecretSource::None, problem: 'SecretNotFound');
        }

        return new ResolvedSecret(SecretSource::Vault, new Secret(trim($value)));
    }

    private function vaultStoredAt(string $identifier, int $owner): ?\DateTimeImmutable
    {
        if ($identifier === '' || $this->vault === null) {
            return null;
        }
        $vault = $this->vault;
        try {
            return Cast::time($this->asOwner($owner, static fn(): int => $vault->getMetadata($identifier)->updatedAt));
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @template T
     *
     * @param callable(): T $read
     *
     * @return T
     */
    private function asOwner(int $owner, callable $read): mixed
    {
        return $owner > 0 && $this->actorContext !== null ? $this->actorContext->runAs($owner, $read) : $read();
    }
}
