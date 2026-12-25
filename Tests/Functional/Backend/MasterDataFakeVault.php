<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Backend;

use Netresearch\NrVault\Domain\Dto\SecretDetails;
use Netresearch\NrVault\Exception\SecretAlreadyExistsException;
use Netresearch\NrVault\Http\VaultHttpClientInterface;
use Netresearch\NrVault\Service\VaultServiceInterface;

/** Keeps secrets in memory. Only what the newsletter calls is built. */
final class MasterDataFakeVault implements VaultServiceInterface
{
    /** @var array<string, string> */
    public array $secrets = [];

    public function store(string $identifier, #[\SensitiveParameter] string $secret, array $options = []): void
    {
        $this->secrets[$identifier] = $secret;
    }

    public function create(string $identifier, #[\SensitiveParameter] string $secret, array $options = []): void
    {
        if (isset($this->secrets[$identifier])) {
            throw new SecretAlreadyExistsException('Secret already exists: ' . $identifier, 1766190003);
        }
        $this->secrets[$identifier] = $secret;
    }

    public function retrieve(string $identifier): ?string
    {
        return $this->secrets[$identifier] ?? null;
    }

    public function retrieveForFrontend(string $identifier): ?string
    {
        return null;
    }

    public function exists(string $identifier): bool
    {
        return isset($this->secrets[$identifier]);
    }

    public function delete(string $identifier, string $reason = ''): void
    {
        unset($this->secrets[$identifier]);
    }

    public function assertDeletable(string $identifier): void {}

    public function rotate(string $identifier, #[\SensitiveParameter] string $newSecret, string $reason = ''): void
    {
        $this->secrets[$identifier] = $newSecret;
    }

    public function setEnabled(string $identifier, bool $enabled, string $reason = ''): void {}

    public function list(?string $pattern = null, bool $includeDisabled = false): array
    {
        return [];
    }

    public function getMetadata(string $identifier): SecretDetails
    {
        throw new \LogicException('Not built in the fake vault.', 1766190001);
    }

    public function http(): VaultHttpClientInterface
    {
        throw new \LogicException('Not built in the fake vault.', 1766190002);
    }
}
