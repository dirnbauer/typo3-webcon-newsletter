<?php

declare(strict_types=1);

return [
    'frontend' => [
        // After the authentication, because the demo button needs the visitor's session. Before the
        // redirect of the site base, which knows no path outside the languages.
        'webconsulting/webcon-newsletter/confirm' => [
            'target' => \Webconsulting\WebconNewsletter\Middleware\ConfirmEndpoint::class,
            'after' => [
                'typo3/cms-frontend/site',
                'typo3/cms-frontend/maintenance-mode',
                'typo3/cms-frontend/authentication',
            ],
            'before' => [
                'typo3/cms-frontend/base-redirect-resolver',
            ],
        ],
    ],
];
