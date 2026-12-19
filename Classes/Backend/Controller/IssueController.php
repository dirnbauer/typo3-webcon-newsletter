<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;

/** Placeholder of package 0, replaced by package 6. */
#[AsController]
final readonly class IssueController
{
    public const string MODULE = 'webcon_newsletter_issues';

    public function __construct(
        private ModuleTemplateFactory $moduleTemplateFactory,
        private LanguageServiceFactory $languageServiceFactory,
    ) {}

    public function listAction(ServerRequestInterface $request): ResponseInterface
    {
        $view = $this->moduleTemplateFactory->create($request);
        $title = $this->languageServiceFactory->createFromUserPreferences($GLOBALS['BE_USER'] ?? null)->sL('webcon_newsletter.modules:issues.title');
        $view->setTitle($title);

        return $view->assign('title', $title)->renderResponse('Backend/Placeholder');
    }

    public function detailAction(ServerRequestInterface $request): ResponseInterface
    {
        $view = $this->moduleTemplateFactory->create($request);
        $title = $this->languageServiceFactory->createFromUserPreferences($GLOBALS['BE_USER'] ?? null)->sL('webcon_newsletter.modules:issues.title');
        $view->setTitle($title);

        return $view->assign('title', $title)->renderResponse('Backend/Placeholder');
    }
}
