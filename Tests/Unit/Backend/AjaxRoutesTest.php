<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit\Backend;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Backend\Middleware\BackendModuleValidator;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use Webconsulting\WebconNewsletter\Backend\Controller\IssueController;

final class AjaxRoutesTest extends TestCase
{
    private mixed $previousBackendUser = null;

    protected function setUp(): void
    {
        $this->previousBackendUser = $GLOBALS['BE_USER'] ?? null;
    }

    protected function tearDown(): void
    {
        $GLOBALS['BE_USER'] = $this->previousBackendUser;
    }

    #[Test]
    public function suggestRouteDeniesUsersWithoutIssuesModuleAccess(): void
    {
        $ajaxRoutes = require __DIR__ . '/../../../Configuration/Backend/AjaxRoutes.php';
        $modules = require __DIR__ . '/../../../Configuration/Backend/Modules.php';
        self::assertIsArray($ajaxRoutes);
        self::assertIsArray($modules);

        $definition = $ajaxRoutes['webcon_newsletter_suggest'] ?? null;
        self::assertIsArray($definition);
        self::assertSame(IssueController::MODULE, $definition['inheritAccessFromModule'] ?? null);
        self::assertArrayHasKey(IssueController::MODULE, $modules);

        $backendUser = self::createStub(BackendUserAuthentication::class);
        $GLOBALS['BE_USER'] = $backendUser;

        $moduleProvider = self::createStub(ModuleProvider::class);
        $moduleProvider->method('accessGranted')
            ->willReturnMap([
                [IssueController::MODULE, $backendUser, false],
            ]);

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->never())->method('handle');

        $route = new Route((string)$definition['path'], $definition);
        $request = (new ServerRequest('https://newsletter.example/typo3/ajax/webcon-newsletter/suggest', 'POST'))
            ->withAttribute('route', $route);

        $validator = new BackendModuleValidator(
            self::createStub(UriBuilder::class),
            $moduleProvider,
            self::createStub(FlashMessageService::class),
            self::createStub(TcaSchemaFactory::class),
        );
        $response = $validator->process($request, $handler);

        self::assertSame(403, $response->getStatusCode());
    }

    #[Test]
    public function suggestRouteAllowsUsersWithIssuesModuleAccess(): void
    {
        $ajaxRoutes = require __DIR__ . '/../../../Configuration/Backend/AjaxRoutes.php';
        self::assertIsArray($ajaxRoutes);
        $definition = $ajaxRoutes['webcon_newsletter_suggest'];

        $backendUser = self::createStub(BackendUserAuthentication::class);
        $GLOBALS['BE_USER'] = $backendUser;

        $moduleProvider = self::createStub(ModuleProvider::class);
        $moduleProvider->method('accessGranted')
            ->willReturnMap([
                [IssueController::MODULE, $backendUser, true],
            ]);

        $expected = new Response();
        $handler = new class($expected) implements RequestHandlerInterface {
            public function __construct(private readonly ResponseInterface $response) {}

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->response;
            }
        };

        $route = new Route((string)$definition['path'], $definition);
        $request = (new ServerRequest('https://newsletter.example/typo3/ajax/webcon-newsletter/suggest', 'POST'))
            ->withAttribute('route', $route);

        $validator = new BackendModuleValidator(
            self::createStub(UriBuilder::class),
            $moduleProvider,
            self::createStub(FlashMessageService::class),
            self::createStub(TcaSchemaFactory::class),
        );
        $response = $validator->process($request, $handler);

        self::assertSame($expected, $response);
    }
}
