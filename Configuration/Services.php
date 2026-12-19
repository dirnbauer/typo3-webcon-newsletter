<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * The integrations with optional extensions. Their classes name classes of an extension that may be
 * absent, so the scan in Services.yaml leaves them out and they are registered here behind
 * class_exists(). This file is read before Services.yaml: define services here, do not look them up.
 *
 * A service that needs an optional extension's service takes it as a nullable argument with the
 * default null: class_exists() says that a package is installed, not that TYPO3 has it active.
 */
return static function (ContainerConfigurator $configurator): void {
    $services = $configurator->services()->defaults()->autowire()->autoconfigure();

    // Package 13.
    if (class_exists(\In2code\Powermail\Finisher\AbstractFinisher::class) && glob(__DIR__ . '/../Classes/Signup/Powermail/*.php')) {
        $services->load('Webconsulting\\WebconNewsletter\\Signup\\Powermail\\', '../Classes/Signup/Powermail/*');
    }
    // Package 14.
    if (class_exists(\In2code\Femanager\Event\FinalCreateEvent::class) && glob(__DIR__ . '/../Classes/Signup/Femanager/*.php')) {
        $services->load('Webconsulting\\WebconNewsletter\\Signup\\Femanager\\', '../Classes/Signup/Femanager/*');
    }
};
