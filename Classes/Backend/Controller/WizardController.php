<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\Components\ComponentFactory;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\FormProtection\FormProtectionFactory;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use Webconsulting\WebconNewsletter\Backend\Access;
use Webconsulting\WebconNewsletter\Backend\Labels;
use Webconsulting\WebconNewsletter\Backend\SiteSelection;
use Webconsulting\WebconNewsletter\Backend\Wizard\StepInterface;
use Webconsulting\WebconNewsletter\Backend\Wizard\StepResult;
use Webconsulting\WebconNewsletter\Backend\Wizard\WizardContext;
use Webconsulting\WebconNewsletter\Configuration\MasterDataFactory;
use Webconsulting\WebconNewsletter\Contract\TransportFactoryInterface;
use Webconsulting\WebconNewsletter\Domain\Enum\IssueState;
use Webconsulting\WebconNewsletter\Domain\Exception\NewsletterException;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Repository\IssueRepository;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * The wizard: seven steps, one page each, one form per page. Every button of a page is a submit
 * button of that form, so whatever the editor presses, what was typed is stored first.
 */
#[AsController]
final readonly class WizardController
{
    public const int STEPS = 7;
    private const string L = 'webcon_newsletter.wizard:';
    private const string ROUTE = IssueController::MODULE . '.wizard';

    /** @var array<int, StepInterface> */
    private array $steps;

    /**
     * @param iterable<StepInterface> $steps
     */
    public function __construct(
        #[AutowireIterator('webcon_newsletter.wizard_step')]
        iterable $steps,
        private ModuleTemplateFactory $moduleTemplateFactory,
        private ComponentFactory $componentFactory,
        private UriBuilder $uriBuilder,
        private PageRenderer $pageRenderer,
        private FormProtectionFactory $formProtectionFactory,
        private SiteSelection $sites,
        private Access $access,
        private Labels $labels,
        private IssueRepository $issues,
        private MasterDataFactory $masterDataFactory,
        private TransportFactoryInterface $transportFactory,
    ) {
        $byNumber = [];
        foreach ($steps as $step) {
            $byNumber[$step->number()] = $step;
        }
        ksort($byNumber);
        $this->steps = $byNumber;
    }

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $site = $this->sites->current($request);
        if ($site === null) {
            return new RedirectResponse((string)$this->uriBuilder->buildUriFromRoute(IssueController::MODULE), 303);
        }
        $issueUid = Cast::int($query['issue'] ?? 0);
        $issue = $issueUid > 0 ? $this->issues->find($issueUid) : null;
        $view = $this->moduleTemplateFactory->create($request);
        if ($issueUid > 0 && ($issue === null || $issue->siteIdentifier !== $site->getIdentifier())) {
            $view->addFlashMessage($this->labels->get(self::L . 'error.issueGone'), '', ContextualFeedbackSeverity::ERROR);

            return new RedirectResponse($this->listUri($site), 303);
        }
        if ($issue !== null && !$issue->state->isEditable()) {
            return new RedirectResponse($this->detailUri($site, $issue), 303);
        }
        $masterData = $this->masterDataFactory->forSite($site);
        $storagePid = $masterData->storagePid > 0 ? $masterData->storagePid : $site->getRootPageId();
        if (!$this->access->isLive() || !$this->access->canEdit($issue->pid ?? $storagePid)) {
            $view->setTitle($this->labels->get('webcon_newsletter.modules:issues.title'));
            $view->addButtonToButtonBar($this->componentFactory->createCloseButton($this->listUri($site)), ButtonBar::BUTTON_POSITION_LEFT, 1);

            return $view->assign('workspace', !$this->access->isLive())->renderResponse('Backend/Wizard/Denied');
        }
        $context = new WizardContext($site, $issue, $masterData, $this->transportFactory->decide($site), $this->access->userId(), $storagePid, $request);

        $number = $issue === null ? 1 : max(1, min(self::STEPS, Cast::int($query['step'] ?? 0)));
        if ($issue !== null && !isset($query['step'])) {
            $number = $this->reachable($context);
        }
        $reachable = $this->reachable($context);
        if ($number > $reachable) {
            $view->addFlashMessage($this->labels->get(self::L . 'error.notYet', ['step' => $number, 'open' => $reachable, 'name' => $this->labels->get(self::L . 'steps.' . $reachable)]), '', ContextualFeedbackSeverity::INFO);

            return new RedirectResponse($this->stepUri($site, $issue, $reachable), 303);
        }
        $step = $this->steps[$number];

        if ($request->getMethod() !== 'POST') {
            return $this->render($view, $context, $step, [], [], Cast::string($query['focus'] ?? ''));
        }

        $post = Cast::map($request->getParsedBody());
        $protection = $this->formProtectionFactory->createFromRequest($request);
        if (!$protection->validateToken(Cast::string($post['__token'] ?? ''), 'webcon_newsletter', 'wizard', (string)$issueUid)) {
            $view->addFlashMessage($this->labels->get(self::L . 'error.token'), '', ContextualFeedbackSeverity::ERROR);

            return new RedirectResponse($this->stepUri($site, $issue, $number), 303);
        }
        [$name, $argument] = array_pad(explode(':', Cast::string($post['action'] ?? 'save'), 2), 2, '');
        $navigation = in_array($name, ['next', 'back', 'goto', 'close'], true);
        try {
            $result = $step->handle($context, $navigation ? 'save' : $name, $argument, $post);
        } catch (NewsletterException $exception) {
            $view->addFlashMessage($this->labels->get($exception->label(), $exception->arguments()) ?: $exception->getMessage(), '', ContextualFeedbackSeverity::ERROR);
            $current = $issue === null ? null : $this->issues->find($issue->uid);

            return new RedirectResponse($current !== null && !$current->state->isEditable() ? $this->detailUri($site, $current) : $this->stepUri($site, $current, $number), 303);
        }
        $after = $result->issue;
        if ($issue !== null && $issue->approvedAt !== null && $issue->state !== IssueState::Draft && $after !== null && $after->state === IssueState::Draft && $name !== 'reopen') {
            $result->notice(StepResult::WARNING, $this->labels->get(self::L . 'approval.withdrawn'));
        }
        if ($after === null) {
            // A new issue without a usable name: nothing exists yet.
            return $this->render($view, $context, $step, $post, $result->errors, '');
        }
        $context = $context->with($after);
        $hasErrors = $result->errors !== [];
        $target = match ($name) {
            'next' => $hasErrors || $result->stay ? $number : min(self::STEPS, $number + 1),
            'back' => max(1, $number - 1),
            'goto' => (int)$argument < $number ? max(1, (int)$argument) : ($hasErrors || $result->stay ? $number : min((int)$argument, $this->reachable($context))),
            default => $number,
        };
        if ($result->toDetail || $name === 'close' || $target !== $number) {
            if ($hasErrors && !$result->toDetail) {
                $view->addFlashMessage($this->labels->get(self::L . 'left.incomplete', ['name' => $this->labels->get(self::L . 'steps.' . $number)]), '', ContextualFeedbackSeverity::WARNING);
            } elseif ($hasErrors) {
                $view->addFlashMessage($result->errors[0]['message'], '', ContextualFeedbackSeverity::ERROR);
            } elseif ($name === 'close') {
                $view->addFlashMessage($this->labels->get(self::L . 'saved.closed', ['name' => $after->title]));
            }
            $this->flash($view, $result);

            return new RedirectResponse(match (true) {
                $result->toDetail => $this->detailUri($site, $after),
                $name === 'close' => $this->listUri($site),
                default => $this->stepUri($site, $after, $target),
            }, 303);
        }
        if ($hasErrors || $result->once !== [] || $issue === null) {
            if ($issue === null && !$hasErrors) {
                return new RedirectResponse($this->stepUri($site, $after, $number), 303);
            }
            foreach ($result->notices as $notice) {
                $view->addFlashMessage($notice['message'], '', self::severity($notice['severity']), false);
            }

            return $this->render($view, $context, $step, [...$post, ...$result->once], $result->errors, $hasErrors ? '' : $result->focus);
        }
        if ($name === 'save') {
            $view->addFlashMessage($this->labels->get(self::L . 'saved'));
        }
        $this->flash($view, $result);

        return new RedirectResponse($this->stepUri($site, $after, $number, $result->focus, $query), 303);
    }

    /**
     * @param array<string, mixed> $input
     * @param list<array{field: string, message: string}> $errors
     */
    private function render(ModuleTemplate $view, WizardContext $context, StepInterface $step, array $input, array $errors, string $focus): ResponseInterface
    {
        $site = $context->site;
        $issue = $context->issue;
        $number = $step->number();
        $reachable = $this->reachable($context);
        $name = $this->labels->get(self::L . 'steps.' . $number);
        $title = $issue === null ? $this->labels->get(self::L . 'title.new') : $issue->title;
        $view->setTitle($title, $this->labels->get(self::L . 'stepOf', ['step' => $number, 'steps' => self::STEPS, 'name' => $name]));
        $view->addButtonToButtonBar($this->componentFactory->createCloseButton($this->listUri($site)), ButtonBar::BUTTON_POSITION_LEFT, 1);
        $this->pageRenderer->addCssFile('EXT:webcon_newsletter/Resources/Public/Css/backend.css');
        $this->pageRenderer->loadJavaScriptModule('@webconsulting/webcon-newsletter/wizard/wizard.js');
        // Without the editor extension the introduction is a plain text field.
        if ($number === 1 && ExtensionManagementUtility::isLoaded('rte_ckeditor')) {
            $this->pageRenderer->loadJavaScriptModule('@typo3/rte-ckeditor/ckeditor5.js');
            $this->pageRenderer->addCssFile('EXT:rte_ckeditor/Resources/Public/Css/editor.css');
        }

        $steps = [];
        foreach (array_keys($this->steps) as $other) {
            $steps[] = [
                'number' => $other,
                'name' => $this->labels->get(self::L . 'steps.' . $other),
                'current' => $other === $number,
                'open' => $other <= $reachable && $issue !== null,
                'done' => $other < $reachable && $other !== $number && $this->steps[$other]->isComplete($context),
            ];
        }
        $messages = [];
        foreach ($errors as $error) {
            $messages[$error['field']][] = $error['message'];
        }

        return $view->assignMultiple([
            ...$step->view($context, $input),
            'site' => $site->getIdentifier(),
            'rootPage' => $site->getRootPageId(),
            'issue' => $issue,
            'issueTitle' => $title,
            'step' => $number,
            'stepName' => $name,
            'stepCount' => self::STEPS,
            'heading' => $this->labels->get(self::L . 'stepOf', ['step' => $number, 'steps' => self::STEPS, 'name' => $name]),
            'steps' => $steps,
            'isLast' => $number === self::STEPS,
            'nextName' => $number < self::STEPS ? $this->labels->get(self::L . 'steps.' . ($number + 1)) : '',
            'isFirst' => $number === 1,
            'action' => $this->stepUri($site, $issue, $number, '', $context->request->getQueryParams()),
            'token' => $this->formProtectionFactory->createFromRequest($context->request)->generateToken('webcon_newsletter', 'wizard', (string)($issue->uid ?? 0)),
            'errors' => $errors,
            'errorCount' => $this->labels->get(self::L . 'errors.title', ['count' => count($errors)]),
            'fieldErrors' => array_map(static fn(array $lines): string => implode(' ', $lines), $messages),
            'focus' => $errors !== [] ? 'nl-errors' : ($focus !== '' ? $focus : 'nl-heading'),
            'approved' => $issue !== null && $issue->state !== IssueState::Draft && $issue->state !== IssueState::Failed && $number < 6,
            'stateLabel' => $issue === null ? '' : $this->labels->get($issue->state->label()),
            'dryRun' => !$context->transport->isLive(),
            'transportReason' => $this->labels->get($context->transport->reason->label()),
            'masterDataUri' => (string)$this->uriBuilder->buildUriFromRoute(MasterDataController::MODULE, ['site' => $site->getIdentifier()]),
            'previewUri' => $issue === null ? '' : (string)$this->uriBuilder->buildUriFromRoute(IssueController::MODULE . '.preview', ['site' => $site->getIdentifier(), 'issue' => $issue->uid]),
            'stepUris' => array_map(fn(int $other): string => $this->stepUri($site, $issue, $other), array_combine(array_keys($this->steps), array_keys($this->steps))),
        ])->renderResponse('Backend/Wizard/Step' . $number);
    }

    /** The furthest step that may be opened: steps 1 to 4 one after the other, then all. */
    private function reachable(WizardContext $context): int
    {
        if ($context->issue === null) {
            return 1;
        }
        foreach ([1, 2, 3, 4] as $number) {
            if (!$this->steps[$number]->isComplete($context)) {
                return $number;
            }
        }

        return self::STEPS;
    }

    private function flash(ModuleTemplate $view, StepResult $result): void
    {
        foreach ($result->notices as $notice) {
            $view->addFlashMessage($notice['message'], '', self::severity($notice['severity']));
        }
    }

    private static function severity(string $severity): ContextualFeedbackSeverity
    {
        return match ($severity) {
            StepResult::ERROR => ContextualFeedbackSeverity::ERROR,
            StepResult::WARNING => ContextualFeedbackSeverity::WARNING,
            StepResult::INFO => ContextualFeedbackSeverity::INFO,
            default => ContextualFeedbackSeverity::OK,
        };
    }

    /** @param array<mixed> $query */
    private function stepUri(Site $site, ?Issue $issue, int $step, string $focus = '', array $query = []): string
    {
        return (string)$this->uriBuilder->buildUriFromRoute(self::ROUTE, array_filter([
            'site' => $site->getIdentifier(),
            'issue' => $issue->uid ?? 0,
            'step' => $issue === null ? 0 : $step,
            ...($step === 5 ? [
                'width' => ($query['width'] ?? '') === '360' ? '360' : '',
                'scheme' => ($query['scheme'] ?? '') === 'dark' ? 'dark' : '',
                'tab' => in_array($query['tab'] ?? '', ['text', 'source'], true) ? $query['tab'] : '',
            ] : []),
            'focus' => $focus,
        ]));
    }

    private function listUri(Site $site): string
    {
        return (string)$this->uriBuilder->buildUriFromRoute(IssueController::MODULE, ['site' => $site->getIdentifier()]);
    }

    private function detailUri(Site $site, Issue $issue): string
    {
        return (string)$this->uriBuilder->buildUriFromRoute(IssueController::MODULE . '.detail', ['site' => $site->getIdentifier(), 'issue' => $issue->uid]);
    }
}
