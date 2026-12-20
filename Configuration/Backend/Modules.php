<?php

declare(strict_types=1);

use Webconsulting\WebconNewsletter\Backend\Controller\ClientTestController;
use Webconsulting\WebconNewsletter\Backend\Controller\IssueController;
use Webconsulting\WebconNewsletter\Backend\Controller\MasterDataController;
use Webconsulting\WebconNewsletter\Backend\Controller\WizardController;

/**
 * Content → Newsletter: a container with an overview of its three pages. An issue belongs to a site,
 * not to a page, so there is no page tree. Live workspace only: what the modules do happens outside
 * TYPO3 and has no workspace version.
 */
$submodule = [
    'parent' => 'webcon_newsletter',
    'access' => 'user',
    'workspaces' => 'live',
    'inheritNavigationComponentFromMainModule' => false,
];
$labels = static fn(string $module): array => [
    'title' => 'webcon_newsletter.modules:' . $module . '.title',
    'description' => 'webcon_newsletter.modules:' . $module . '.description',
    'shortDescription' => 'webcon_newsletter.modules:' . $module . '.short_description',
];

return [
    'webcon_newsletter' => [
        'parent' => 'content',
        'position' => ['bottom'],
        'access' => 'user',
        'workspaces' => 'live',
        'path' => '/module/content/newsletter',
        'iconIdentifier' => 'webcon-newsletter-module',
        'inheritNavigationComponentFromMainModule' => false,
        'labels' => $labels('newsletter'),
        'appearance' => [
            'dependsOnSubmodules' => true,
        ],
        'showSubmoduleOverview' => true,
    ],
    IssueController::MODULE => [
        ...$submodule,
        'position' => ['before' => '*'],
        'path' => '/module/content/newsletter/issues',
        'iconIdentifier' => 'webcon-newsletter-issue',
        'labels' => $labels('issues'),
        'routes' => [
            '_default' => ['target' => IssueController::class . '::listAction'],
            'detail' => ['path' => '/detail', 'target' => IssueController::class . '::detailAction'],
            'preview' => ['path' => '/preview', 'target' => IssueController::class . '::previewAction'],
            'wizard' => ['path' => '/wizard', 'target' => WizardController::class . '::handleRequest'],
        ],
    ],
    MasterDataController::MODULE => [
        ...$submodule,
        'position' => ['after' => IssueController::MODULE],
        'path' => '/module/content/newsletter/master-data',
        'iconIdentifier' => 'webcon-newsletter-masterdata',
        'labels' => $labels('masterdata'),
        'routes' => [
            '_default' => ['target' => MasterDataController::class . '::handleRequest'],
        ],
    ],
    ClientTestController::MODULE => [
        ...$submodule,
        'position' => ['after' => MasterDataController::MODULE],
        'path' => '/module/content/newsletter/client-tests',
        'iconIdentifier' => 'webcon-newsletter-clienttests',
        'labels' => $labels('clienttests'),
        'routes' => [
            '_default' => ['target' => ClientTestController::class . '::handleRequest'],
        ],
    ],
];
