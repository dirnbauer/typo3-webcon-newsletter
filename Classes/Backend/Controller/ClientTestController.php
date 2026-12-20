<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ComponentFactory;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\FormProtection\FormProtectionFactory;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use Webconsulting\WebconNewsletter\Backend\Access;
use Webconsulting\WebconNewsletter\Backend\SiteSelection;
use Webconsulting\WebconNewsletter\ClientTest\BuiltInChecks;
use Webconsulting\WebconNewsletter\ClientTest\FixtureService;
use Webconsulting\WebconNewsletter\ClientTest\ProviderCatalogue;
use Webconsulting\WebconNewsletter\ClientTest\ServiceRegistry;
use Webconsulting\WebconNewsletter\Configuration\MasterDataFactory;
use Webconsulting\WebconNewsletter\Contract\ClientTestServiceInterface;
use Webconsulting\WebconNewsletter\Contract\TransportFactoryInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Dto\TestResult;
use Webconsulting\WebconNewsletter\Domain\Enum\CheckState;
use Webconsulting\WebconNewsletter\Domain\Exception\NewsletterException;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Repository\IssueRepository;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * How an issue will look in mail programs: checks that run here, and the way to a testing service
 * that opens the mail in real programs. The service is paid at the provider; nothing here books or
 * pays anything.
 */
#[AsController]
final class ClientTestController
{
    public const string MODULE = 'webcon_newsletter_clienttests';
    private const string DOMAIN = 'webcon_newsletter.clienttests';
    private const int ISSUES = 12;

    private ?LanguageService $lang = null;

    public function __construct(
        private readonly ModuleTemplateFactory $moduleTemplateFactory,
        private readonly ComponentFactory $componentFactory,
        private readonly UriBuilder $uriBuilder,
        private readonly LanguageServiceFactory $languageServiceFactory,
        private readonly FormProtectionFactory $formProtectionFactory,
        private readonly SiteSelection $sites,
        private readonly Access $access,
        private readonly IssueRepository $issues,
        private readonly BuiltInChecks $checks,
        private readonly ServiceRegistry $services,
        private readonly ProviderCatalogue $providers,
        private readonly MasterDataFactory $masterDataFactory,
        private readonly TransportFactoryInterface $transportFactory,
        private readonly PageRenderer $pageRenderer,
    ) {}

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $this->lang = $this->languageServiceFactory->createFromUserPreferences($this->access->user());
        $view = $this->moduleTemplateFactory->create($request);
        $view->setTitle($this->reference('webcon_newsletter.modules:clienttests.title'));
        if (!$this->access->may('clienttests')) {
            return $view->renderResponse('Backend/ClientTest/Denied')->withStatus(403);
        }
        $site = $this->sites->current($request);
        if ($site === null) {
            return $view->renderResponse('Backend/ClientTest/NoSite');
        }
        $this->pageRenderer->addCssFile('EXT:webcon_newsletter/Resources/Public/Css/backend.css');
        $body = Cast::map($request->getParsedBody());
        $all = $this->issues->findBySite($site->getIdentifier());
        $issue = $this->chosen($all, Cast::int($body['issue'] ?? $request->getQueryParams()['issue'] ?? 0));
        if ($request->getMethod() !== 'POST') {
            return $this->show($view, $request, $site, $all, $issue);
        }
        if (!$this->formProtectionFactory->createFromRequest($request)->validateToken(Cast::string($body['token'] ?? ''), 'webcon_newsletter', 'clienttests', $site->getIdentifier())) {
            $view->addFlashMessage($this->t('flash.token'), '', ContextualFeedbackSeverity::ERROR);

            return $this->back($site, $issue);
        }

        return $this->send($view, $site, $issue);
    }

    private function send(ModuleTemplate $view, Site $site, ?Issue $issue): ResponseInterface
    {
        $service = $this->services->forSite($site);
        if ($issue === null || $service === null) {
            $view->addFlashMessage($this->t($issue === null ? 'flash.noIssue' : 'flash.noService'), '', ContextualFeedbackSeverity::ERROR);

            return $this->back($site, $issue);
        }
        try {
            $result = $service->submit($issue, $this->access->userId());
        } catch (NewsletterException $exception) {
            $view->addFlashMessage($this->reference($exception->label(), $exception->arguments()), $this->t('flash.failed'), ContextualFeedbackSeverity::ERROR);

            return $this->back($site, $issue);
        }
        [$title, $text, $severity] = $this->answer($result);
        $view->addFlashMessage($text, $title, $severity);

        return $this->back($site, $issue, true);
    }

    /**
     * Brevo's answer in words. Every address that did not get the mail is named with the reason and
     * what to do about it.
     *
     * @return array{string, string, ContextualFeedbackSeverity}
     */
    private function answer(TestResult $result): array
    {
        if ($result->dryRun) {
            return [$this->t('flash.dryrun.title'), $this->t('flash.dryrun'), ContextualFeedbackSeverity::INFO];
        }
        $lines = [];
        foreach (['sent' => $result->sent, 'blocked' => $result->blocked, 'unknown' => $result->unknown, 'withoutList' => $result->withoutList] as $kind => $addresses) {
            if ($addresses !== []) {
                $lines[] = $this->t('flash.' . $kind, ['addresses' => implode(', ', $addresses)]);
            }
        }
        if ($lines === []) {
            $lines[] = $this->t('flash.nothing');
        }

        return $result->isSuccess() && $result->sent !== []
            ? [$this->t('flash.sent.title'), implode(' ', $lines), ContextualFeedbackSeverity::OK]
            : [$this->t('flash.refused.title'), implode(' ', $lines), ContextualFeedbackSeverity::ERROR];
    }

    /**
     * @param list<Issue> $all
     */
    private function show(ModuleTemplate $view, ServerRequestInterface $request, Site $site, array $all, ?Issue $issue): ResponseInterface
    {
        $this->docHeader($view, $site);
        $live = $this->transportFactory->decide($site)->isLive();
        $service = $this->services->forSite($site);
        $data = $this->masterDataFactory->forSite($site)->clientTest;
        $chosen = $this->services->selectable()[$data->service] ?? null;
        $mode = match (true) {
            !$live => 'dryrun',
            $service !== null => 'ready',
            $chosen !== null => 'incomplete',
            default => 'none',
        };
        $results = [];
        $failure = '';
        if ($issue !== null) {
            try {
                $results = $this->checks->forIssue($issue);
            } catch (NewsletterException $exception) {
                $failure = $this->reference($exception->label(), $exception->arguments());
            } catch (\Throwable) {
                $failure = $this->t('checks.failed.unknown');
            }
        }
        $report = $issue !== null && $service !== null ? $service->report($issue) : null;
        $showReport = $report !== null && ($request->getQueryParams()['report'] ?? '') === '1';
        $masterData = $this->access->may('masterdata');

        return $view->assignMultiple([
            'siteTitle' => Cast::string($site->getConfiguration()['websiteTitle'] ?? '') ?: $site->getIdentifier(),
            'issues' => array_map(fn(Issue $candidate): array => $this->issueView($site, $candidate, $issue), array_slice($all, 0, self::ISSUES)),
            'moreIssues' => max(0, count($all) - self::ISSUES),
            'issue' => $issue === null ? null : ['uid' => $issue->uid, 'title' => $issue->title],
            'checks' => array_map($this->checkView(...), $results),
            'checksFailure' => $failure,
            'summary' => $this->summary($results),
            'mode' => $mode,
            'isDryRun' => $mode === 'dryrun',
            'isReady' => $mode === 'ready',
            'isIncomplete' => $mode === 'incomplete',
            'isNone' => $mode === 'none',
            'service' => [
                'label' => $service === null ? '' : $this->reference($service->getLabel()),
                'address' => $mode === 'dryrun' ? FixtureService::INBOX : $data->inboxAddress,
                'reportUrl' => str_starts_with((string)$report?->url, 'https://') ? (string)$report?->url : '',
            ],
            'report' => $showReport ? [
                'example' => $report->example,
                'screenshots' => array_map(static fn(array $shot): array => [...$shot, 'remote' => str_starts_with($shot['image'], 'https://')], $report->screenshots),
            ] : null,
            'mayMasterData' => $masterData,
            'masterDataUri' => $masterData
                ? (string)$this->uriBuilder->buildUriFromRoute(MasterDataController::MODULE, ['site' => $site->getIdentifier()])->withFragment('f-clientTest-service')
                : '',
            'providers' => $this->providerViews(),
            'token' => $this->formProtectionFactory->createFromRequest($request)->generateToken('webcon_newsletter', 'clienttests', $site->getIdentifier()),
            'action' => (string)$this->uriBuilder->buildUriFromRoute(self::MODULE, ['site' => $site->getIdentifier()]),
        ])->renderResponse('Backend/ClientTest/Index');
    }

    /**
     * @param list<Issue> $all
     */
    private function chosen(array $all, int $uid): ?Issue
    {
        foreach ($all as $issue) {
            if ($issue->uid === $uid) {
                return $issue;
            }
        }

        // Nothing chosen yet: the issue somebody worked on last is the one to look at.
        return $uid === 0 ? ($all[0] ?? null) : null;
    }

    /**
     * @return array{uid: int, title: string, date: string, state: string, active: bool, uri: string}
     */
    private function issueView(Site $site, Issue $issue, ?Issue $chosen): array
    {
        return [
            'uid' => $issue->uid,
            'title' => $issue->title,
            'date' => $this->day($issue->issueDate),
            'state' => $this->reference($issue->state->label()),
            'active' => $issue->uid === $chosen?->uid,
            'uri' => (string)$this->uriBuilder->buildUriFromRoute(self::MODULE, ['site' => $site->getIdentifier(), 'issue' => $issue->uid])->withFragment('checks'),
        ];
    }

    /**
     * @return array{title: string, message: string, details: list<string>, state: string, badge: string, stateLabel: string}
     */
    private function checkView(PreflightResult $result): array
    {
        return [
            'title' => $this->t('check.' . ($result->check === 'textMissing' ? 'text' : $result->check) . '.title'),
            'message' => $this->reference($result->message, $result->arguments),
            'details' => $result->details,
            'state' => $result->state->value,
            'badge' => match ($result->state) {
                CheckState::Passed => 'success',
                CheckState::Warning => 'warning',
                CheckState::Blocking => 'danger',
            },
            'stateLabel' => $this->t('state.' . $result->state->value),
        ];
    }

    /**
     * @param list<PreflightResult> $results
     *
     * @return array{blocking: int, warnings: int, clean: bool, text: string}
     */
    private function summary(array $results): array
    {
        $count = static fn(CheckState $state): int => count(array_filter($results, static fn(PreflightResult $result): bool => $result->state === $state));
        $blocking = $count(CheckState::Blocking);
        $warnings = $count(CheckState::Warning);

        return [
            'blocking' => $blocking,
            'warnings' => $warnings,
            'clean' => $blocking + $warnings === 0,
            'text' => match (true) {
                $blocking > 0 => $this->t('summary.blocking', ['count' => $blocking]),
                $warnings > 0 => $this->t('summary.warnings', ['count' => $warnings]),
                default => $this->t('summary.passed', ['count' => count($results)]),
            },
        ];
    }

    /**
     * @return list<array{name: string, since: string, facts: string, payment: string, price: string, url: string, link: string, recommended: bool}>
     */
    private function providerViews(): array
    {
        $views = [];
        foreach ($this->providers->all() as $provider) {
            $day = $provider['readOn'] === '' ? '' : $this->day(new \DateTimeImmutable($provider['readOn']));
            $views[] = [
                'name' => $provider['name'],
                'since' => $provider['since'] === '' ? '' : $this->t('provider.since', ['year' => $provider['since']]),
                'facts' => $this->t('provider.' . $provider['id'] . '.facts', [], ''),
                'payment' => $this->t('provider.' . $provider['id'] . '.payment', [], ''),
                'price' => match (true) {
                    $day === '' => $this->t('provider.price.undated'),
                    $provider['price'] === '' => $this->t('provider.price.none', ['date' => $day]),
                    default => $this->t('provider.price', ['price' => $provider['price'], 'plan' => $provider['plan'], 'date' => $day]),
                },
                'url' => $provider['url'],
                'link' => $this->t('provider.link', ['name' => $provider['name']]),
                'recommended' => $provider['recommended'],
            ];
        }

        return $views;
    }

    private function day(\DateTimeImmutable $day): string
    {
        $formatter = new \IntlDateFormatter((string)($this->lang?->getLocale() ?? 'en'), \IntlDateFormatter::LONG, \IntlDateFormatter::NONE, $day->getTimezone());

        return (string)$formatter->format($day);
    }

    private function docHeader(ModuleTemplate $view, Site $site): void
    {
        $sites = $this->sites->available();
        if (count($sites) < 2) {
            return;
        }
        $menu = $this->componentFactory->createMenu()->setIdentifier('newsletter-site')->setLabel($this->t('site'));
        foreach ($sites as $candidate) {
            $menu->addMenuItem($this->componentFactory->createMenuItem()
                ->setTitle(Cast::string($candidate->getConfiguration()['websiteTitle'] ?? '') ?: $candidate->getIdentifier())
                ->setHref((string)$this->uriBuilder->buildUriFromRoute(self::MODULE, ['site' => $candidate->getIdentifier()]))
                ->setActive($candidate->getIdentifier() === $site->getIdentifier()));
        }
        $view->getDocHeaderComponent()->getMenuRegistry()->addMenu($menu);
    }

    private function back(Site $site, ?Issue $issue, bool $report = false): ResponseInterface
    {
        $parameters = ['site' => $site->getIdentifier()] + ($issue === null ? [] : ['issue' => $issue->uid]) + ($report ? ['report' => 1] : []);

        return new RedirectResponse($this->uriBuilder->buildUriFromRoute(self::MODULE, $parameters)->withFragment('programs'), 303);
    }

    /**
     * @param array<string|int, string|int> $arguments
     */
    private function t(string $id, array $arguments = [], ?string $default = null): string
    {
        return (string)($this->lang?->translate($id, self::DOMAIN, $arguments, $default) ?? $id);
    }

    /**
     * @param array<string|int, string|int> $arguments
     */
    private function reference(string $reference, array $arguments = []): string
    {
        [$domain, $id] = array_pad(explode(':', $reference, 2), 2, '');

        return $id === '' ? $reference : (string)($this->lang?->translate($id, $domain, $arguments) ?? $reference);
    }
}
