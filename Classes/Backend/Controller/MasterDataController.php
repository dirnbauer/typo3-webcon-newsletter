<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;

/** Placeholder of package 0, replaced by package 7. */
#[AsController]
final readonly class MasterDataController
{
    public const string MODULE = 'webcon_newsletter_masterdata';

    public function __construct(
        private ModuleTemplateFactory $moduleTemplateFactory,
        private LanguageServiceFactory $languageServiceFactory,
    ) {}

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $view = $this->moduleTemplateFactory->create($request);
        $title = $this->languageServiceFactory->createFromUserPreferences($GLOBALS['BE_USER'] ?? null)->sL('webcon_newsletter.modules:masterdata.title');
        $view->setTitle($title);

        return $view->assign('title', $title)->renderResponse('Backend/Placeholder');
    }
}
