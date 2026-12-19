<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use TYPO3\CMS\Core\Http\RequestFactory;
use Webconsulting\WebconNewsletter\Tests\Support\FixtureCheck;
use Webconsulting\WebconNewsletter\Tests\Support\FixtureSource;
use Webconsulting\WebconNewsletter\Tests\Support\ScriptedRequestFactory;

/** Tests fetch services that nothing else asks for. Without this the container drops them. */
return static function (ContainerConfigurator $configurator, ContainerBuilder $builder): void {
    $services = $configurator->services()->defaults()->autoconfigure();
    $services->set(FixtureSource::class);
    $services->set(FixtureCheck::class);
    $builder->addCompilerPass(new class implements CompilerPassInterface {
        public function process(ContainerBuilder $container): void
        {
            // Nothing reaches the network.
            $container->getDefinition(RequestFactory::class)
                ->setClass(ScriptedRequestFactory::class)
                ->setFactory(null)
                ->setArguments([])
                ->setPublic(true);
            foreach ([...$container->getDefinitions(), ...$container->getAliases()] as $id => $service) {
                if (str_starts_with($id, 'Webconsulting\\WebconNewsletter\\')) {
                    $service->setPublic(true);
                }
            }
        }
    });
};
