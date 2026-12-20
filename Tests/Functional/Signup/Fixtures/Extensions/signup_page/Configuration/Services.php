<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use TYPO3\CMS\Core\Http\RequestFactory;
use Webconsulting\WebconNewsletter\Tests\Support\SharedRequests;

return static function (ContainerConfigurator $configurator, ContainerBuilder $builder): void {
    // After the pass of newsletter_fixtures, which gives every container a factory of its own.
    $builder->addCompilerPass(new class implements CompilerPassInterface {
        public function process(ContainerBuilder $container): void
        {
            $container->getDefinition(RequestFactory::class)->setFactory([SharedRequests::class, 'factory']);
        }
    }, PassConfig::TYPE_BEFORE_OPTIMIZATION, -10);
};
