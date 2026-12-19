<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use Webconsulting\WebconNewsletter\Contract\TransportFactoryInterface;
use Webconsulting\WebconNewsletter\Domain\Enum\StatusPage;
use Webconsulting\WebconNewsletter\Signup\ConfirmationService;
use Webconsulting\WebconNewsletter\Signup\DemoToken;
use Webconsulting\WebconNewsletter\Signup\Page\BuiltInAnswer;
use Webconsulting\WebconNewsletter\Signup\Page\DemoNotice;
use Webconsulting\WebconNewsletter\Signup\Page\StatusPageResolver;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * Takes the person who comes from Brevo's link, and sends them on to a page without the token: so no
 * token lands in a page cache, a referrer or a statistics tool. Also serves the built-in answers.
 */
final readonly class ConfirmEndpoint implements MiddlewareInterface
{
    private const array HEADERS = [
        'Cache-Control' => 'no-store',
        'Referrer-Policy' => 'no-referrer',
        'X-Robots-Tag' => 'noindex',
    ];

    public function __construct(
        private ConfirmationService $confirmationService,
        private StatusPageResolver $statusPageResolver,
        private BuiltInAnswer $builtInAnswer,
        private DemoToken $demoToken,
        private TransportFactoryInterface $transportFactory,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $site = $request->getAttribute('site');
        $path = $request->getUri()->getPath();
        $isDemo = isset($request->getQueryParams()[DemoNotice::PARAMETER]);
        if (!$site instanceof Site || (!$isDemo && !str_contains($path, '/_newsletter/'))) {
            return $handler->handle($request);
        }
        $language = $request->getAttribute('language');
        $language = $language instanceof SiteLanguage ? $language : $site->getDefaultLanguage();
        $tail = self::tail($path, $site, $language);
        if ($isDemo || $tail === ConfirmationService::PATH) {
            return self::withHeaders($this->confirm($request, $site, $language));
        }
        $statusPage = str_starts_with($tail, StatusPageResolver::BUILT_IN_PATH)
            ? StatusPage::tryFrom(substr($tail, strlen(StatusPageResolver::BUILT_IN_PATH)))
            : null;

        return $statusPage === null
            ? $handler->handle($request)
            : self::withHeaders($this->builtInAnswer->response($site, $language, $statusPage));
    }

    private function confirm(ServerRequestInterface $request, Site $site, SiteLanguage $language): ResponseInterface
    {
        if ($request->getMethod() !== 'GET') {
            // A confirmation changes a record, so a HEAD request must not be one.
            return new Response('php://temp', 405, ['Allow' => 'GET']);
        }
        $query = $request->getQueryParams();
        $token = Cast::string($query['t'] ?? '');
        if ($token === '' && isset($query[DemoNotice::PARAMETER]) && !$this->transportFactory->decide($site)->isLive()) {
            $token = $this->demoToken->read($request);
        }
        $confirmation = $this->confirmationService->confirm($site, $token);

        return new RedirectResponse(
            $this->statusPageResolver->uri($site, $confirmation->languageId ?? $language->getLanguageId(), $confirmation->statusPage),
            303,
        );
    }

    /** The path below the base of the language, or of the site where the language has a path of its own. */
    private static function tail(string $path, Site $site, SiteLanguage $language): string
    {
        foreach ([$language->getBase()->getPath(), $site->getBase()->getPath()] as $base) {
            $base = rtrim($base, '/');
            if (str_starts_with($path, $base . '/_newsletter/')) {
                return rtrim(substr($path, strlen($base)), '/');
            }
        }

        return '';
    }

    private static function withHeaders(ResponseInterface $response): ResponseInterface
    {
        foreach (self::HEADERS as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $response;
    }
}
