<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\Components\ComponentFactory;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\FormProtection\FormProtectionFactory;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use Webconsulting\WebconNewsletter\Backend\Access;
use Webconsulting\WebconNewsletter\Backend\Labels;
use Webconsulting\WebconNewsletter\Backend\SiteSelection;
use Webconsulting\WebconNewsletter\Configuration\MasterData;
use Webconsulting\WebconNewsletter\Configuration\MasterDataFactory;
use Webconsulting\WebconNewsletter\Contract\AccountDirectoryInterface;
use Webconsulting\WebconNewsletter\Contract\EmailRendererInterface;
use Webconsulting\WebconNewsletter\Contract\HandoverServiceInterface;
use Webconsulting\WebconNewsletter\Contract\TransportFactoryInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\RecipientList;
use Webconsulting\WebconNewsletter\Domain\Dto\Segment;
use Webconsulting\WebconNewsletter\Domain\Enum\IssueState;
use Webconsulting\WebconNewsletter\Domain\Enum\LogAction;
use Webconsulting\WebconNewsletter\Domain\Enum\TrackingDecision;
use Webconsulting\WebconNewsletter\Domain\Exception\NewsletterException;
use Webconsulting\WebconNewsletter\Domain\Exception\TransportException;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Model\LogEntry;
use Webconsulting\WebconNewsletter\Domain\Repository\IssueRepository;
use Webconsulting\WebconNewsletter\Domain\Repository\ItemRepository;
use Webconsulting\WebconNewsletter\Domain\Repository\LogRepository;
use Webconsulting\WebconNewsletter\Email\EmailDocumentFactory;
use Webconsulting\WebconNewsletter\Email\TokenRepository;
use Webconsulting\WebconNewsletter\Legal\RequiredFields;
use Webconsulting\WebconNewsletter\Support\Cast;

/** The issues of a site: the list, the screen of a handed-over issue, and the mail itself for previews. */
#[AsController]
final readonly class IssueController
{
    public const string MODULE = 'webcon_newsletter_issues';
    private const string L = 'webcon_newsletter.issues:';

    public function __construct(
        private ModuleTemplateFactory $moduleTemplateFactory,
        private ComponentFactory $componentFactory,
        private IconFactory $iconFactory,
        private UriBuilder $uriBuilder,
        private PageRenderer $pageRenderer,
        private FormProtectionFactory $formProtectionFactory,
        private SiteSelection $sites,
        private Access $access,
        private Labels $labels,
        private IssueRepository $issues,
        private ItemRepository $items,
        private LogRepository $log,
        private MasterDataFactory $masterDataFactory,
        private TransportFactoryInterface $transportFactory,
        private AccountDirectoryInterface $directory,
        private HandoverServiceInterface $handover,
        private EmailDocumentFactory $documentFactory,
        private EmailRendererInterface $renderer,
        private TokenRepository $tokens,
    ) {}

    public function listAction(ServerRequestInterface $request): ResponseInterface
    {
        $view = $this->moduleTemplateFactory->create($request);
        $view->setTitle($this->labels->get('webcon_newsletter.modules:issues.title'));
        $this->pageRenderer->addCssFile('EXT:webcon_newsletter/Resources/Public/Css/backend.css');
        $site = $this->sites->current($request);
        if ($site === null) {
            return $view->renderResponse('Backend/Issue/NoSite');
        }
        $masterData = $this->masterDataFactory->forSite($site);
        $storagePid = $masterData->storagePid > 0 ? $masterData->storagePid : $site->getRootPageId();
        $canEdit = $this->access->isLive() && $this->access->canEdit($storagePid);
        if ($request->getMethod() === 'POST') {
            return $this->act($request, $view, $site, $canEdit, $this->uri(self::MODULE, $site));
        }

        $this->siteMenu($view, $site);
        $newUri = $this->uri(self::MODULE . '.wizard', $site);
        if ($canEdit) {
            $view->addButtonToButtonBar(
                $this->componentFactory->createLinkButton()->setHref($newUri)->setTitle($this->labels->get(self::L . 'new'))
                    ->setShowLabelText(true)->setIcon($this->iconFactory->getIcon('actions-plus', IconSize::SMALL)),
                ButtonBar::BUTTON_POSITION_LEFT,
                1,
            );
        }
        $view->getDocHeaderComponent()->setShortcutContext(self::MODULE, $this->labels->get('webcon_newsletter.modules:issues.title'), ['site' => $site->getIdentifier()]);
        $this->pageRenderer->loadJavaScriptModule('@webconsulting/webcon-newsletter/wizard/wizard.js');

        $filter = IssueState::tryFrom(Cast::string($request->getQueryParams()['state'] ?? ''));
        $all = $this->issues->findBySite($site->getIdentifier());
        $shown = $filter === null ? $all : array_values(array_filter($all, static fn(Issue $issue): bool => $issue->state === $filter));
        $names = $this->recipientNames($site);
        $states = [];
        foreach (IssueState::cases() as $state) {
            $states[] = ['value' => $state->value, 'label' => $this->labels->get($state->label()), 'selected' => $state === $filter];
        }

        return $view->assignMultiple([
            ...$this->chrome($site, $masterData),
            'issues' => array_map(fn(Issue $issue): array => $this->row($site, $issue, $names, $canEdit), $shown),
            'total' => count($all),
            'countText' => $this->labels->get(self::L . 'count', ['count' => count($shown), 'total' => count($all)]),
            'filter' => $filter === null ? '' : $filter->value,
            'states' => $states,
            'filterAction' => $this->uri(self::MODULE, $site),
            'filterFields' => self::query($this->uri(self::MODULE, $site)),
            'canEdit' => $canEdit,
            'newUri' => $newUri,
            'action' => $this->uri(self::MODULE, $site, array_filter(['state' => $filter?->value])),
            'token' => $this->formProtectionFactory->createFromRequest($request)->generateToken('webcon_newsletter', 'issues'),
            'gaps' => $this->gaps($masterData),
        ])->renderResponse('Backend/Issue/List');
    }

    public function detailAction(ServerRequestInterface $request): ResponseInterface
    {
        $view = $this->moduleTemplateFactory->create($request);
        $this->pageRenderer->addCssFile('EXT:webcon_newsletter/Resources/Public/Css/backend.css');
        $site = $this->sites->current($request);
        $issue = $this->issues->find(Cast::int($request->getQueryParams()['issue'] ?? 0));
        if ($site === null || $issue === null || $issue->siteIdentifier !== $site->getIdentifier()) {
            $view->addFlashMessage($this->labels->get('webcon_newsletter.wizard:error.issueGone'), '', ContextualFeedbackSeverity::ERROR);

            return new RedirectResponse((string)$this->uriBuilder->buildUriFromRoute(self::MODULE), 303);
        }
        $masterData = $this->masterDataFactory->forSite($site);
        $canEdit = $this->access->isLive() && $this->access->canEdit($issue->pid);
        $self = $this->uri(self::MODULE . '.detail', $site, ['issue' => $issue->uid]);
        if ($request->getMethod() === 'POST') {
            return $this->act($request, $view, $site, $canEdit, $self);
        }
        $view->setTitle($issue->title, $this->labels->get($issue->state->label()));
        $view->addButtonToButtonBar($this->componentFactory->createCloseButton($this->uri(self::MODULE, $site)), ButtonBar::BUTTON_POSITION_LEFT, 1);
        $this->pageRenderer->loadJavaScriptModule('@webconsulting/webcon-newsletter/wizard/wizard.js');

        $error = TransportException::fromLog(Cast::map(json_decode($issue->lastError, true)));
        $tracking = $masterData->legal->tracking === TrackingDecision::Consent;
        $statistics = [];
        if ($issue->state === IssueState::Sent) {
            foreach (['delivered', 'hardBounces', 'softBounces', 'unsubscriptions', 'complaints', ...($tracking ? ['uniqueViews', 'uniqueClicks'] : [])] as $key) {
                $statistics[] = ['label' => $this->labels->get(self::L . 'statistics.' . $key), 'value' => $issue->statistics[$key] ?? 0];
            }
        }
        $mayHandOver = $canEdit && $this->access->may('handover');

        return $view->assignMultiple([
            ...$this->chrome($site, $masterData),
            'issue' => $issue,
            'state' => $issue->state->value,
            'stateLabel' => $this->labels->get($issue->state->label()),
            'stateHelp' => $this->labels->get(self::L . 'state.' . $issue->state->value . '.help', ['time' => $this->labels->date($issue->sendAt, true)]),
            'facts' => array_values(array_filter([
                ['label' => $this->labels->get(self::L . 'column.issueDate'), 'value' => $this->labels->date($issue->issueDate)],
                ['label' => $this->labels->get(self::L . 'column.sendDate'), 'value' => $this->labels->date($issue->sendAt, true) ?: $this->labels->get(self::L . 'sendDate.open')],
                ['label' => $this->labels->get(self::L . 'column.recipients'), 'value' => $this->recipients($issue, $this->recipientNames($site))],
                ['label' => $this->labels->get(self::L . 'detail.subject'), 'value' => $issue->subject],
                $issue->brevoCampaignId > 0 ? ['label' => $this->labels->get(self::L . ($issue->transport?->value === 'brevo' ? 'detail.campaign' : 'detail.campaignDryRun')), 'value' => (string)$issue->brevoCampaignId] : null,
                $issue->approvedAt !== null ? ['label' => $this->labels->get(self::L . 'detail.approved'), 'value' => $this->access->userName($issue->approvedBy) . ', ' . $this->labels->date($issue->approvedAt, true)] : null,
                $issue->sentAt !== null ? ['label' => $this->labels->get(self::L . 'detail.sent'), 'value' => $this->labels->date($issue->sentAt, true)] : null,
            ])),
            'campaignUrl' => $this->handover->campaignUrl($issue),
            'lastError' => $error === null ? '' : ($this->labels->get($error->label(), $error->arguments()) ?: $error->getMessage()),
            'timeline' => array_map($this->timelineRow(...), $this->log->findByIssue($issue->uid)),
            'statistics' => $statistics,
            'statisticsReadAt' => $this->labels->date($issue->statisticsReadAt, true),
            'tracking' => $tracking,
            'hasSnapshot' => $issue->htmlSnapshot !== '',
            'previewUri' => $this->uri(self::MODULE . '.preview', $site, ['issue' => $issue->uid]),
            'wizardUri' => $this->uri(self::MODULE . '.wizard', $site, ['issue' => $issue->uid]),
            'canContinue' => $canEdit && $issue->state->isEditable(),
            'canCancel' => $mayHandOver && $issue->state === IssueState::Scheduled,
            'canLookUp' => $mayHandOver && in_array($issue->state, [IssueState::Unknown, IssueState::HandingOver], true),
            'action' => $self,
            'token' => $this->formProtectionFactory->createFromRequest($request)->generateToken('webcon_newsletter', 'issues'),
        ])->renderResponse('Backend/Issue/Detail');
    }

    /**
     * The mail as HTML, for the sandboxed frames of the preview. An approved issue shows its snapshot,
     * which is what Brevo gets.
     */
    public function previewAction(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $site = $this->sites->current($request);
        $issue = $this->issues->find(Cast::int($query['issue'] ?? 0));
        if ($site === null || $issue === null || $issue->siteIdentifier !== $site->getIdentifier()) {
            return $this->frame('<p>' . htmlspecialchars($this->labels->get('webcon_newsletter.wizard:error.issueGone')) . '</p>', 404);
        }
        $preset = Cast::string($query['preset'] ?? '');
        try {
            $html = $issue->htmlSnapshot !== '' && $preset === ''
                ? $issue->htmlSnapshot
                : $this->renderer->render($this->documentFactory->forIssue($issue, $this->tokens->has($preset) ? $preset : ''))->html;
        } catch (\Throwable) {
            return $this->frame('<p>' . htmlspecialchars($this->labels->get('webcon_newsletter.wizard:step5.failure.title')) . '</p>', 500);
        }
        // Links open nothing: the frame is sandboxed, and a preview is not the place to leave from.
        $html = (string)preg_replace('/<head([^>]*)>/i', '<head$1><base target="_blank">', $html, 1);
        // The switch of step 5 decides, not the colour scheme of the editor's own screen.
        $scheme = Cast::string($request->getQueryParams()['scheme'] ?? '');
        if ($scheme === 'light' || $scheme === 'dark') {
            $html = (string)preg_replace('/\(\s*prefers-color-scheme\s*:\s*dark\s*\)/i', $scheme === 'dark' ? 'all' : 'not all', $html);
        }

        return $this->frame($html);
    }

    private function frame(string $html, int $status = 200): ResponseInterface
    {
        return new HtmlResponse($html, $status, [
            // The mail's own inline styles and remote images, and nothing else: no script, no frame, no form.
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src https: http: data:",
            'X-Robots-Tag' => 'noindex',
            'Cache-Control' => 'no-store',
        ]);
    }

    private function act(ServerRequestInterface $request, ModuleTemplate $view, Site $site, bool $canEdit, string $back): ResponseInterface
    {
        $post = Cast::map($request->getParsedBody());
        [$name, $argument] = array_pad(explode(':', Cast::string($post['action'] ?? ''), 2), 2, '');
        $issue = $this->issues->find((int)$argument);
        $user = $this->access->userId();
        $valid = $this->formProtectionFactory->createFromRequest($request)->validateToken(Cast::string($post['__token'] ?? ''), 'webcon_newsletter', 'issues');
        if (!$valid || !$canEdit || $issue === null || $issue->siteIdentifier !== $site->getIdentifier()) {
            $view->addFlashMessage($this->labels->get(self::L . 'error.denied'), '', ContextualFeedbackSeverity::ERROR);

            return new RedirectResponse($back, 303);
        }
        try {
            switch ($name) {
                case 'delete':
                    $this->issues->delete($issue);
                    $view->addFlashMessage($this->labels->get(self::L . 'deleted', ['name' => $issue->title]));
                    break;
                case 'duplicate':
                    $copy = $this->duplicate($site, $issue, $user);
                    $view->addFlashMessage($this->labels->get(self::L . 'duplicated', ['name' => $issue->title]), '', ContextualFeedbackSeverity::INFO);

                    return new RedirectResponse($this->uri(self::MODULE . '.wizard', $site, ['issue' => $copy->uid, 'step' => 1]), 303);
                case 'cancel':
                case 'lookUp':
                    if (!$this->access->may('handover')) {
                        $view->addFlashMessage($this->labels->get(self::L . 'error.denied'), '', ContextualFeedbackSeverity::ERROR);
                        break;
                    }
                    $after = $name === 'cancel' ? $this->handover->cancelSchedule($issue, $user) : $this->handover->lookUp($issue, $user);
                    $view->addFlashMessage($this->labels->get(self::L . ($name === 'cancel' ? 'cancelled' : 'lookedUp.' . ($after->brevoCampaignId > 0 ? 'found' : 'notFound')), ['name' => $issue->title]));
                    break;
            }
        } catch (NewsletterException $exception) {
            $view->addFlashMessage($this->labels->get($exception->label(), $exception->arguments()) ?: $exception->getMessage(), '', ContextualFeedbackSeverity::ERROR);
        }

        return new RedirectResponse($back, 303);
    }

    /** A new draft with the same texts, sources, recipients and theme. Items are collected again. */
    private function duplicate(Site $site, Issue $issue, int $user): Issue
    {
        $title = '';
        for ($number = 1; $number < 50; $number++) {
            $title = mb_substr($this->labels->get(self::L . 'copyOf', ['name' => $issue->title, 'number' => $number]), 0, 120);
            if (!$this->issues->isTitleTaken($site->getIdentifier(), $title)) {
                break;
            }
        }

        return $this->issues->create($site->getIdentifier(), $issue->pid, [
            'title' => $title,
            'occasion' => $issue->occasion,
            'sys_language_uid' => $issue->languageId,
            'issue_date' => new \DateTimeImmutable('today'),
            'subject' => $issue->subject,
            'preheader' => $issue->preheader,
            'intro' => $issue->intro,
            'sources' => $issue->sources,
            'list_ids' => $issue->listIds,
            'segment_ids' => $issue->segmentIds,
            'exclusion_list_ids' => $issue->exclusionListIds,
            'sender_id' => $issue->senderId,
            'reply_to' => $issue->replyTo,
            'preset' => $issue->preset,
        ], $user);
    }

    /**
     * @param array<string, array<int, string>> $names
     *
     * @return array<string, mixed>
     */
    private function row(Site $site, Issue $issue, array $names, bool $canEdit): array
    {
        try {
            $language = $site->getLanguageById($issue->languageId)->getTitle();
        } catch (\InvalidArgumentException) {
            $language = '#' . $issue->languageId;
        }
        $editable = $issue->state->isEditable();
        $mayHandOver = $canEdit && $this->access->may('handover');

        return [
            'uid' => $issue->uid,
            'title' => $issue->title,
            'occasion' => $issue->occasion,
            'issueDate' => $this->labels->date($issue->issueDate),
            'language' => $language,
            'state' => $issue->state->value,
            'stateLabel' => $this->labels->get($issue->state->label()),
            'sendDate' => $this->labels->date($issue->sendAt, true),
            'recipients' => $this->recipients($issue, $names),
            'changed' => $this->labels->date($issue->changedAt, true),
            'openUri' => $editable && $canEdit
                ? $this->uri(self::MODULE . '.wizard', $site, ['issue' => $issue->uid])
                : $this->uri(self::MODULE . '.detail', $site, ['issue' => $issue->uid]),
            'continue' => $editable && $canEdit,
            'detailUri' => $issue->state === IssueState::Draft ? '' : $this->uri(self::MODULE . '.detail', $site, ['issue' => $issue->uid]),
            'isSent' => $issue->state === IssueState::Sent,
            'previewUri' => $this->items->findByIssue($issue->uid, false) === [] && $issue->htmlSnapshot === '' ? '' : $this->uri(self::MODULE . '.preview', $site, ['issue' => $issue->uid]),
            'canDuplicate' => $canEdit,
            'canDelete' => $canEdit && $issue->state === IssueState::Draft,
            'canCancel' => $mayHandOver && $issue->state === IssueState::Scheduled,
            'campaignUrl' => $this->handover->campaignUrl($issue),
            'deleteText' => $this->labels->get(self::L . 'delete.confirm', ['name' => $issue->title]),
            'cancelText' => $this->labels->get(self::L . 'cancel.confirm', ['name' => $issue->title]),
        ];
    }

    /**
     * @return array<string, array<int, string>> "lists" and "segments": id => name, as far as Brevo's last answer goes
     */
    private function recipientNames(Site $site): array
    {
        $names = ['lists' => [], 'segments' => []];
        foreach ($this->directory->lists($site)->value ?? [] as $list) {
            /** @var RecipientList $list */
            $names['lists'][$list->id] = $list->name;
        }
        foreach ($this->directory->segments($site)->value ?? [] as $segment) {
            /** @var Segment $segment */
            $names['segments'][$segment->id] = $segment->name;
        }

        return $names;
    }

    /**
     * @param array<string, array<int, string>> $names
     */
    private function recipients(Issue $issue, array $names): string
    {
        $parts = [
            ...array_map(static fn(int $id): string => $names['lists'][$id] ?? '#' . $id, $issue->listIds),
            ...array_map(static fn(int $id): string => $names['segments'][$id] ?? '#' . $id, $issue->segmentIds),
        ];

        return $parts === [] ? $this->labels->get(self::L . 'recipients.none') : implode(', ', $parts);
    }

    /**
     * @return array<string, mixed>
     */
    private function timelineRow(LogEntry $entry): array
    {
        $detail = $entry->detail;
        $text = match ($entry->action) {
            LogAction::StateChanged => $this->labels->get(self::L . 'log.fromTo', [
                'from' => $this->labels->get('webcon_newsletter.domain:state.' . Cast::string($detail['from'] ?? 'draft')),
                'to' => $this->labels->get('webcon_newsletter.domain:state.' . Cast::string($detail['to'] ?? 'draft')),
            ]),
            LogAction::Collected => $this->labels->get(self::L . 'log.collected', ['included' => Cast::int($detail['included'] ?? 0), 'excluded' => Cast::int($detail['excluded'] ?? 0)]),
            LogAction::TestSent => $this->labels->get(self::L . 'log.testSent', ['count' => Cast::int($detail['sent'] ?? 0)]),
            LogAction::DryRun => $this->labels->get(self::L . 'log.dryRun', ['call' => Cast::string($detail['call'] ?? '')]),
            LogAction::Error => (static fn(?TransportException $error, Labels $labels): string => $error === null ? Cast::string($detail['message'] ?? '') : $labels->get($error->label(), $error->arguments()))(TransportException::fromLog($detail), $this->labels),
            default => '',
        };

        return [
            'time' => $this->labels->date($entry->createdAt, true),
            'iso' => $entry->createdAt->format(DATE_ATOM),
            'action' => $this->labels->get($entry->action->label()),
            'user' => $entry->user > 0 ? $this->access->userName($entry->user) : $this->labels->get(self::L . 'log.system'),
            'text' => $text,
            'isError' => $entry->action === LogAction::Error,
        ];
    }

    /**
     * The banner of every screen: where an issue would go, and why.
     *
     * @return array<string, mixed>
     */
    private function chrome(Site $site, MasterData $masterData): array
    {
        $decision = $this->transportFactory->decide($site);
        $account = $decision->isLive() ? $this->directory->account($site)->value : null;

        return [
            'site' => $site->getIdentifier(),
            'siteTitle' => SiteSelection::label($site),
            'live' => $decision->isLive(),
            'transportReason' => $this->labels->get($decision->reason->label()),
            'accountText' => $account === null ? '' : $this->labels->get(self::L . 'transport.brevo', ['name' => $account->name, 'plan' => $account->plan]),
            'workspace' => !$this->access->isLive(),
            'masterDataUri' => $this->uri(MasterDataController::MODULE, $site),
            'mayMasterData' => $this->access->may('masterdata'),
            'storageMissing' => $masterData->storagePid <= 0,
        ];
    }

    /**
     * What the master data still lack for a hand-over, in the editor's words.
     *
     * @return list<string>
     */
    private function gaps(MasterData $masterData): array
    {
        $gaps = array_map(
            fn(string $field): string => $this->labels->get('webcon_newsletter.preflight:field.' . $field) ?: $field,
            RequiredFields::missing($masterData->legal->profiles, $masterData->company),
        );
        foreach (['imprint' => $masterData->legal->imprintPid, 'privacy' => $masterData->legal->privacyPid] as $page => $pid) {
            if ($pid <= 0) {
                $gaps[] = $this->labels->get(self::L . 'gap.' . $page);
            }
        }
        if ($masterData->legal->tracking === TrackingDecision::Undecided) {
            $gaps[] = $this->labels->get(self::L . 'gap.tracking');
        }

        return $gaps;
    }

    /**
     * The query of a backend address as fields of a GET form, which would drop it otherwise.
     *
     * @return array<string, string>
     */
    private static function query(string $uri): array
    {
        parse_str((string)parse_url($uri, PHP_URL_QUERY), $fields);

        return array_map(Cast::string(...), Cast::map($fields));
    }

    private function siteMenu(ModuleTemplate $view, Site $current): void
    {
        $available = $this->sites->available();
        if (count($available) < 2) {
            return;
        }
        $menu = $view->getDocHeaderComponent()->getMenuRegistry()->makeMenu();
        $menu->setIdentifier('webconNewsletterSite');
        $menu->setLabel($this->labels->get(self::L . 'site'));
        foreach ($available as $site) {
            $menu->addMenuItem(
                $menu->makeMenuItem()->setTitle(SiteSelection::label($site))->setHref($this->uri(self::MODULE, $site))
                    ->setActive($current->getIdentifier() === $site->getIdentifier()),
            );
        }
        $view->getDocHeaderComponent()->getMenuRegistry()->addMenu($menu);
    }

    /**
     * @param array<string, int|string> $parameters
     */
    private function uri(string $route, Site $site, array $parameters = []): string
    {
        return (string)$this->uriBuilder->buildUriFromRoute($route, ['site' => $site->getIdentifier(), ...$parameters]);
    }
}
