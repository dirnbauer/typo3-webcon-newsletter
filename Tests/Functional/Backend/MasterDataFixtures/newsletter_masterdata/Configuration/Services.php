<?php

declare(strict_types=1);

use Netresearch\NrVault\Service\VaultServiceInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Webconsulting\WebconNewsletter\Tests\Functional\Backend\MasterDataFakeVault;
use Webconsulting\WebconNewsletter\Tests\Functional\Backend\MasterDataFixtureForms;

return static function (ContainerConfigurator $configurator): void {
    $services = $configurator->services()->defaults()->autoconfigure()->public();
    $services->set(MasterDataFakeVault::class);
    $services->alias(VaultServiceInterface::class, MasterDataFakeVault::class)->public();
    $services->set(MasterDataFixtureForms::class);
};
