<?php

declare(strict_types=1);

use Webconsulting\WebconNewsletter\Backend\Controller\IssueController;
use Webconsulting\WebconNewsletter\Backend\Controller\WizardApiController;

return [
    // One AI draft for one item of an issue (wizard, step 3).
    'webcon_newsletter_suggest' => [
        'path' => '/webcon-newsletter/suggest',
        'methods' => ['POST'],
        'target' => WizardApiController::class . '::suggestAction',
        'inheritAccessFromModule' => IssueController::MODULE,
    ],
];
