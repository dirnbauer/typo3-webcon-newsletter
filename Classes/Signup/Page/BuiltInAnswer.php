<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup\Page;

use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use Webconsulting\WebconNewsletter\Configuration\MasterDataFactory;
use Webconsulting\WebconNewsletter\Contract\TransportFactoryInterface;
use Webconsulting\WebconNewsletter\Domain\Enum\StatusPage;
use Webconsulting\WebconNewsletter\Signup\ConfirmationService;
use Webconsulting\WebconNewsletter\Support\Cast;

/** The plain answer of a site that has no page for a status: the same text, without a design. */
readonly class BuiltInAnswer
{
    public function __construct(
        private PageTexts $pageTexts,
        private MasterDataFactory $masterDataFactory,
        private TransportFactoryInterface $transportFactory,
    ) {}

    public function response(Site $site, SiteLanguage $language, StatusPage $statusPage): ResponseInterface
    {
        $code = $language->getLocale()->getLanguageCode();
        $texts = $this->pageTexts->forLanguage($site, $code);
        $page = PageTexts::of($texts, $statusPage);
        $text = static fn(mixed $value): string => htmlspecialchars(Cast::string($value));

        $main = '<h1>' . $text($page['title'] ?? '') . '</h1><p>' . $text($page['lead'] ?? '') . '</p>';
        $help = Cast::map($page['help'] ?? []);
        if ($help !== []) {
            $main .= '<h2>' . $text($help['header'] ?? '') . '</h2><p>' . $text($help['content'] ?? '') . '</p>';
            $email = $this->masterDataFactory->forSite($site)->company->email;
            if ($email !== '') {
                $main .= '<p><a href="mailto:' . $text($email) . '">' . $text($email) . '</a></p>';
            }
        }
        $demo = Cast::map($page['demo'] ?? []);
        if ($demo !== [] && !$this->transportFactory->decide($site)->isLive()) {
            $main .= '<h2>' . $text($demo['header'] ?? '') . '</h2><p>' . $text($demo['description_text'] ?? '') . '</p>'
                . '<p><a href="' . $text(rtrim($site->getBase()->getPath(), '/') . ConfirmationService::PATH . '?' . DemoNotice::QUERY) . '">' . $text($demo['cta_text'] ?? '') . '</a></p>';
        }
        $siteName = $text(Cast::string($site->getConfiguration()['websiteTitle'] ?? '') ?: $language->getBase()->getHost());
        $main .= '<p><a href="' . $text((string)$language->getBase()) . '">' . ($siteName ?: '/') . '</a></p>';

        return new HtmlResponse(
            '<!DOCTYPE html><html lang="' . $text($this->pageTexts->has($code) ? $language->getLocale()->getName() : 'en') . '"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="color-scheme" content="light dark">'
            . '<meta name="robots" content="noindex,nofollow"><title>' . $text($page['title'] ?? '') . '</title></head><body><main>' . $main . '</main></body></html>',
        );
    }
}
