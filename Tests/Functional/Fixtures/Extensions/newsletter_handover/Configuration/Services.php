<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Fixtures\Extensions\newsletter_handover\Configuration;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Webconsulting\WebconNewsletter\Contract\EmailRendererInterface;
use Webconsulting\WebconNewsletter\Contract\PreflightRunnerInterface;
use Webconsulting\WebconNewsletter\Tests\Support\FixturePreflight;
use Webconsulting\WebconNewsletter\Tests\Support\FixtureRenderer;
use Webconsulting\WebconNewsletter\Tests\Support\GmailRecorder;
use Webconsulting\WebconNewsletter\Transport\SingleTestMail;

/** The hand-over is tested without the real e-mail and without the real checks. */
return static function (ContainerConfigurator $configurator, ContainerBuilder $builder): void {
    $services = $configurator->services()->defaults()->autowire()->public();
    $services->set(GmailRecorder::class);
    $services->set(FixtureRenderer::class);
    $services->set(FixturePreflight::class);
    $builder->addCompilerPass(new class implements CompilerPassInterface {
        public function process(ContainerBuilder $container): void
        {
            $container->setAlias(SingleTestMail::class, GmailRecorder::class)->setPublic(true);
            $container->setAlias(EmailRendererInterface::class, FixtureRenderer::class)->setPublic(true);
            $container->setAlias(PreflightRunnerInterface::class, FixturePreflight::class)->setPublic(true);
        }
    });
};
