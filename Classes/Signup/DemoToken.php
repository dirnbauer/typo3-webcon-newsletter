<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

/**
 * In the dry run no mail exists, and the page "Check your inbox" is cached and shows no token. So
 * the token waits in the visitor's session until the demo button opens the endpoint.
 */
readonly class DemoToken
{
    private const string KEY = 'webcon_newsletter_demo';

    public function keep(string $token): void
    {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        if ($request instanceof ServerRequestInterface) {
            self::user($request)?->setAndSaveSessionData(self::KEY, $token);
        }
    }

    public function read(ServerRequestInterface $request): string
    {
        $token = self::user($request)?->getSessionData(self::KEY);

        return is_string($token) ? $token : '';
    }

    private static function user(ServerRequestInterface $request): ?FrontendUserAuthentication
    {
        $user = $request->getAttribute('frontend.user');

        return $user instanceof FrontendUserAuthentication ? $user : null;
    }
}
