<?php

declare(strict_types=1);

use Composer\InstalledVersions;

// The TYPO3 14 editions require a licensed repository. Keep scanning the
// adapters for references, but only analyse them with their real dependencies.
$classes = dirname(__DIR__, 2) . '/Classes';
$exclude = [];
if (!InstalledVersions::isInstalled('in2code/femanager')) {
    $exclude[] = $classes . '/Domain/Model/FemanagerUser.php';
    foreach (['AccountSubscription', 'DeleteListener', 'ProfileListener', 'RegistrationListener', 'StateViewHelper', 'SubscribeField'] as $name) {
        $exclude[] = $classes . '/Signup/Femanager/' . $name . '.php';
    }
}
if (!InstalledVersions::isInstalled('in2code/powermail')) {
    foreach (['ConsentLabel', 'FormSignup', 'NewsletterFinisher', 'SignupOnly'] as $name) {
        $exclude[] = $classes . '/Signup/Powermail/' . $name . '.php';
    }
}

return ['parameters' => ['excludePaths' => ['analyse' => $exclude]]];
