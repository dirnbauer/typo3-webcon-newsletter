<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\Components\ComponentFactory;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\FormProtection\FormProtectionFactory;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use Webconsulting\WebconNewsletter\Backend\Access;
use Webconsulting\WebconNewsletter\Backend\MasterData\Completeness;
use Webconsulting\WebconNewsletter\Backend\MasterData\MasterDataForm;
use Webconsulting\WebconNewsletter\Backend\MasterData\SignupFormProviderInterface;
use Webconsulting\WebconNewsletter\Backend\SiteSelection;
use Webconsulting\WebconNewsletter\ClientTest\FixtureService;
use Webconsulting\WebconNewsletter\Configuration\DesignData;
use Webconsulting\WebconNewsletter\Configuration\MasterData;
use Webconsulting\WebconNewsletter\Configuration\MasterDataFactory;
use Webconsulting\WebconNewsletter\Configuration\SecretResolver;
use Webconsulting\WebconNewsletter\Configuration\SettingsFile;
use Webconsulting\WebconNewsletter\Contract\AccountDirectoryInterface;
use Webconsulting\WebconNewsletter\Contract\ClientTestServiceInterface;
use Webconsulting\WebconNewsletter\Contract\TransportFactoryInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\DirectoryRead;
use Webconsulting\WebconNewsletter\Domain\Enum\ColorScheme;
use Webconsulting\WebconNewsletter\Domain\Enum\ConsentState;
use Webconsulting\WebconNewsletter\Domain\Enum\DeliveryState;
use Webconsulting\WebconNewsletter\Domain\Enum\TrackingDecision;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportName;
use Webconsulting\WebconNewsletter\Domain\Exception\NewsletterException;
use Webconsulting\WebconNewsletter\Domain\Model\ConsentRecord;
use Webconsulting\WebconNewsletter\Email\TokenRepository;
use Webconsulting\WebconNewsletter\Legal\LawProfile;
use Webconsulting\WebconNewsletter\Signup\ConsentRepository;
use Webconsulting\WebconNewsletter\Signup\ConsentTextProvider;
use Webconsulting\WebconNewsletter\Signup\RequestSender;
use Webconsulting\WebconNewsletter\Signup\SignupHealth;
use Webconsulting\WebconNewsletter\Support\Cast;
use Webconsulting\WebconNewsletter\Transport\TransportFactory;

/**
 * The master data of a site: one form in seven groups, saved as a whole into the site settings. The
 * API key goes to the vault and never comes back to the browser.
 *
 * @phpstan-import-type Field from MasterDataForm
 * @phpstan-import-type Value from MasterDataForm
 * @phpstan-import-type Problem from MasterDataForm
 * @phpstan-import-type Gap from Completeness
 */
#[AsController]
final class MasterDataController
{
    public const string MODULE = 'webcon_newsletter_masterdata';
    public const string FORM_ID = 'newsletter-masterdata';
    private const string DOMAIN = 'webcon_newsletter.masterdata';
    /** Where Brevo shows a domain's DKIM and DMARC state. */
    private const string BREVO_DOMAINS = 'https://app.brevo.com/senders/domain/list';
    private const int PAGE_DEPTH = 3;
    private const int PAGE_LIMIT = 400;

    private ?LanguageService $lang = null;

    /**
     * @param iterable<SignupFormProviderInterface> $formProviders
     * @param iterable<ClientTestServiceInterface> $clientTests
     */
    public function __construct(
        private readonly ModuleTemplateFactory $moduleTemplateFactory,
        private readonly ComponentFactory $componentFactory,
        private readonly UriBuilder $uriBuilder,
        private readonly PageRenderer $pageRenderer,
        private readonly LanguageServiceFactory $languageServiceFactory,
        private readonly FormProtectionFactory $formProtectionFactory,
        private readonly ConnectionPool $connectionPool,
        private readonly ResourceFactory $resourceFactory,
        private readonly SiteSelection $sites,
        private readonly Access $access,
        private readonly MasterDataForm $form,
        private readonly MasterDataFactory $masterDataFactory,
        private readonly SettingsFile $settingsFile,
        private readonly SecretResolver $secretResolver,
        private readonly TransportFactoryInterface $transportFactory,
        private readonly AccountDirectoryInterface $directory,
        private readonly ConsentRepository $consents,
        private readonly ConsentTextProvider $consentTexts,
        private readonly RequestSender $requestSender,
        private readonly SignupHealth $signupHealth,
        private readonly TokenRepository $tokens,
        #[AutowireIterator('webcon_newsletter.signup_forms')]
        private readonly iterable $formProviders,
        #[AutowireIterator('webcon_newsletter.client_test')]
        private readonly iterable $clientTests,
    ) {}

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $this->lang = $this->languageServiceFactory->createFromUserPreferences($this->access->user());
        $view = $this->moduleTemplateFactory->create($request);
        $view->setTitle($this->reference('webcon_newsletter.modules:masterdata.title'));
        if (!$this->access->may('masterdata')) {
            return $view->renderResponse('Backend/MasterData/Denied')->withStatus(403);
        }
        $site = $this->sites->current($request);
        if ($site === null) {
            return $view->renderResponse('Backend/MasterData/NoSite');
        }
        if ($request->getMethod() !== 'POST') {
            return $this->show($view, $request, $site);
        }
        $body = Cast::map($request->getParsedBody());
        if (!$this->formProtectionFactory->createFromRequest($request)->validateToken(Cast::string($body['token'] ?? ''), 'webcon_newsletter', 'masterdata', $site->getIdentifier())) {
            $view->addFlashMessage($this->t('flash.token'), '', ContextualFeedbackSeverity::ERROR);

            return $this->back($site);
        }

        return match (Cast::string($body['action'] ?? 'save')) {
            'test' => $this->testConnection($view, $site),
            'reload' => $this->reload($view, $site),
            'createList' => $this->createList($view, $site, $body),
            'sendAgain' => $this->sendAgain($view, $site, Cast::int($body['consent'] ?? 0)),
            default => $this->save($view, $request, $site, $body),
        };
    }

    /**
     * @param array<string, mixed> $body
     */
    private function save(ModuleTemplate $view, ServerRequestInterface $request, Site $site, array $body): ResponseInterface
    {
        $groups = $this->form->groups($site);
        $current = $this->form->current($site, $groups);
        [$values, $problems] = $this->form->read($site, $groups, Cast::map($body['data'] ?? []), $current, $this->choices($site, $current));
        if ($problems !== []) {
            return $this->show($view, $request, $site, $values, $problems);
        }
        $changed = array_filter($values, static fn(int|string|bool|array $value, string $key): bool => $value !== $current[$key], ARRAY_FILTER_USE_BOTH);
        $settings = [];
        foreach ($changed as $key => $value) {
            $settings[MasterDataFactory::PREFIX . $key] = $value;
        }
        if (!$this->settingsFile->isWritable($site)) {
            return $this->show($view, $request, $site, $values, [], $settings);
        }
        try {
            $key = trim(Cast::string($body['apiKey'] ?? ''));
            $user = $this->access->userId();
            if ($key !== '' && $user > 0 && $this->secretResolver->isVaultAvailable()) {
                $settings = [...$settings, ...$this->secretResolver->storeBrevo($site, $key, $user)];
                $view->addFlashMessage($this->t('flash.keyStored'));
            }
            $written = $this->settingsFile->write($site, $settings);
        } catch (NewsletterException $exception) {
            $view->addFlashMessage($this->reference($exception->label(), $exception->arguments()), '', ContextualFeedbackSeverity::ERROR, false);

            return $this->show($view, $request, $site, $values);
        }
        // Another key, transport or account: what was read before says nothing now.
        $this->directory->forget($site);
        $view->addFlashMessage(
            $written === [] ? $this->t('flash.unchanged') : $this->t('flash.saved', ['count' => count($written)]),
            '',
            $written === [] ? ContextualFeedbackSeverity::INFO : ContextualFeedbackSeverity::OK,
        );

        return $this->back($site);
    }

    private function testConnection(ModuleTemplate $view, Site $site): ResponseInterface
    {
        $read = $this->directory->account($site, true);
        $account = $read->value;
        if ($read->error !== null || $account === null) {
            $view->addFlashMessage($this->failure($read), $this->t('flash.test.failed'), ContextualFeedbackSeverity::ERROR);
        } elseif ($account->fictional) {
            $view->addFlashMessage($this->t('flash.test.dryrun', ['name' => $account->name]), '', ContextualFeedbackSeverity::INFO);
        } else {
            $arguments = ['name' => $account->name, 'plan' => $account->plan, 'credits' => $account->credits ?? 0];
            $view->addFlashMessage($this->t($account->credits === null ? 'flash.test.live.noCredits' : 'flash.test.live', $arguments));
        }

        return $this->back($site, 'brevo');
    }

    private function reload(ModuleTemplate $view, Site $site): ResponseInterface
    {
        $this->directory->forget($site);
        $read = $this->directory->lists($site, true);
        if ($read->error !== null) {
            $view->addFlashMessage($this->failure($read), '', ContextualFeedbackSeverity::ERROR);
        } else {
            $view->addFlashMessage($this->t('flash.reloaded'), '', ContextualFeedbackSeverity::INFO);
        }

        return $this->back($site, 'brevo');
    }

    /**
     * The one place that creates a list in Brevo.
     *
     * @param array<string, mixed> $body
     */
    private function createList(ModuleTemplate $view, Site $site, array $body): ResponseInterface
    {
        $name = trim(Cast::string($body['listName'] ?? ''));
        $folderId = Cast::int($body['listFolder'] ?? 0);
        $folders = array_column(Cast::list($this->directory->folders($site)->value), 'id');
        if ($name === '' || mb_strlen($name) > 100 || !in_array($folderId, $folders, true)) {
            $view->addFlashMessage($this->t('flash.list.invalid'), '', ContextualFeedbackSeverity::ERROR);

            return $this->back($site, 'create-list');
        }
        try {
            $list = $this->transportFactory->forSite($site)->createList($name, $folderId);
        } catch (NewsletterException $exception) {
            $view->addFlashMessage($this->reference($exception->label(), $exception->arguments()), $this->t('flash.list.failed'), ContextualFeedbackSeverity::ERROR);

            return $this->back($site, 'create-list');
        }
        $this->directory->forget($site);
        $view->addFlashMessage($this->t('flash.list.created', ['name' => $list->name, 'id' => $list->id]));

        return $this->back($site, MasterDataForm::id('signup.listIds'));
    }

    private function sendAgain(ModuleTemplate $view, Site $site, int $consent): ResponseInterface
    {
        $sent = $this->requestSender->sendAgain($site, $consent);
        $view->addFlashMessage($this->t($sent ? 'flash.sentAgain' : 'flash.notSentAgain'), '', $sent ? ContextualFeedbackSeverity::OK : ContextualFeedbackSeverity::WARNING);

        return $this->back($site, 'requests');
    }

    /**
     * @param array<string, Value>|null $submitted what the form held when it could not be saved
     * @param array<string, Problem> $problems
     * @param array<string, Value>|null $toCopy the changes a read-only settings file could not take
     */
    private function show(ModuleTemplate $view, ServerRequestInterface $request, Site $site, ?array $submitted = null, array $problems = [], ?array $toCopy = null): ResponseInterface
    {
        $groups = $this->form->groups($site);
        $current = $this->form->current($site, $groups);
        $values = $submitted ?? $current;
        $choices = $this->choices($site, $current);
        $data = $this->masterDataFactory->freshForSite($site);
        $languages = MasterDataForm::languages($site);
        $decision = $this->transportFactory->decide($site);
        $secret = $this->secretResolver->brevo($data);
        $gaps = Completeness::gaps($data, $languages, $secret->isFound());
        $gapKeys = array_column($gaps, 'level', 'key');
        $lists = $this->directory->lists($site);

        $labels = [];
        $viewGroups = [];
        foreach ($groups as $name => $fields) {
            $viewFields = [];
            foreach ($fields as $field) {
                $viewField = $this->fieldView($field, $values[$field['key']], $choices[$field['source'] === '' && $field['type'] === 'page' ? 'pages' : $field['source']] ?? [], $problems[$field['key']] ?? null, $gapKeys[$field['key']] ?? '');
                $labels[$field['key']] = $viewField['label'];
                $viewFields[] = $viewField;
            }
            $missing = count(array_filter($gaps, static fn(array $gap): bool => $gap['group'] === $name && ($gap['level'] === 'required' || $decision->isLive())));
            $later = count(array_filter($gaps, static fn(array $gap): bool => $gap['group'] === $name)) - $missing;
            $viewGroups[] = ['name' => $name, 'title' => $this->t('group.' . $name), 'intro' => $this->t('group.' . $name . '.intro'), 'fields' => $viewFields, 'missing' => $missing, 'later' => $later];
        }
        $labels['apiKey'] = $this->t('key.label');
        // Fields that are missing for the same reason share one entry.
        $describe = function (array $gaps) use ($labels): array {
            $entries = [];
            foreach ($gaps as $gap) {
                $entry = $gap['group'] . ':' . $gap['why'];
                $entries[$entry] ??= ['group' => $this->t('group.' . $gap['group']), 'why' => $this->t('why.' . $gap['why']), 'fields' => []];
                $entries[$entry]['fields'][] = ['label' => $labels[$gap['key']] ?? $gap['key'], 'anchor' => MasterDataForm::id($gap['key'])];
            }

            return array_values($entries);
        };
        $required = array_values(array_filter($gaps, static fn(array $gap): bool => $gap['level'] === 'required' || $decision->isLive()));
        $later = array_values(array_filter($gaps, static fn(array $gap): bool => $gap['level'] === 'live' && !$decision->isLive()));
        $errorList = [];
        foreach ($problems as $key => $problem) {
            $errorList[] = ['label' => $labels[$key] ?? $key, 'message' => $this->t('error.' . $problem['id'], $problem['args']), 'anchor' => MasterDataForm::id($key)];
        }

        $this->pageRenderer->loadJavaScriptModule('@webconsulting/webcon-newsletter/masterdata.js');
        $this->docHeader($view, $site);
        $keyStoredAt = $this->secretResolver->brevoStoredAt($data);
        $folders = $this->directory->folders($site);

        return $view->assignMultiple([
            'site' => $site,
            'siteTitle' => Cast::string($site->getConfiguration()['websiteTitle'] ?? '') ?: $site->getIdentifier(),
            'formId' => self::FORM_ID,
            'action' => (string)$this->uriBuilder->buildUriFromRoute(self::MODULE, ['site' => $site->getIdentifier()]),
            'token' => $this->formProtectionFactory->createFromRequest($request)->generateToken('webcon_newsletter', 'masterdata', $site->getIdentifier()),
            'groups' => $viewGroups,
            'errors' => $errorList,
            'required' => $describe($required),
            'requiredCount' => count($required),
            'later' => $describe($later),
            'laterCount' => count($later),
            'transport' => [
                'live' => $decision->isLive(),
                'locked' => TransportFactory::isLocked(),
                'title' => $this->t($decision->isLive() ? 'transport.live.title' : 'transport.dryrun.title'),
                'text' => $this->reference($decision->reason->label()),
            ],
            'health' => array_map(fn($code): string => $code->value . ': ' . $this->reference($code->editorLabel()), $this->signupHealth->errors($site)),
            'key' => [
                'vault' => $this->secretResolver->isVaultAvailable(),
                'found' => $secret->isFound(),
                'source' => $this->reference($secret->source->label()),
                'storedAt' => $keyStoredAt?->format('Y-m-d') ?? '',
                'problem' => $secret->problem,
                'environment' => SecretResolver::BREVO_ENVIRONMENT,
            ],
            'lists' => ['readAt' => $lists->readAt?->format('Y-m-d H:i') ?? '', 'error' => $lists->error === null ? '' : $this->failure($lists)],
            'folders' => Cast::list($folders->value),
            'sender' => $this->senderState($site, $data),
            'brevoDomains' => self::BREVO_DOMAINS,
            'doubleOptIn' => $this->t(array_filter($data->signup->templateIds) !== [] || !$decision->isLive() ? 'signup.doubleOptIn.yes' : 'signup.doubleOptIn.no'),
            'consentVersions' => $this->consentVersions($site),
            'forms' => $this->forms($site, $data, $decision->isLive()),
            'requests' => array_map($this->requestView(...), $this->consents->findOpen($site->getIdentifier(), 50)),
            'writable' => $this->settingsFile->isWritable($site),
            'settingsPath' => 'config/sites/' . $site->getIdentifier() . '/settings.yaml',
            'showCopy' => $toCopy !== null,
            'toCopy' => $toCopy === null ? '' : implode("\n", array_map(static fn(string $key, int|string|bool|array $value): string => $key . ': ' . Yaml::dump($value, 0), array_keys($toCopy), $toCopy)),
        ])->renderResponse('Backend/MasterData/Index')->withStatus($problems === [] ? 200 : 422);
    }

    /**
     * @param Field $field
     * @param Value $value
     * @param array<array-key, string> $choices
     * @param Problem|null $problem
     *
     * @return array<string, mixed>
     */
    private function fieldView(array $field, int|string|bool|array $value, array $choices, ?array $problem, string $gap): array
    {
        $id = MasterDataForm::id($field['key']);
        $selected = is_array($value) ? $value : [Cast::string($value)];
        $options = [];
        foreach ($choices as $optionValue => $label) {
            $optionValue = (string)$optionValue;
            $options[] = [
                'value' => $optionValue,
                'label' => $label,
                'help' => $field['type'] === 'radio' ? $this->t('option.' . $field['source'] . '.' . $optionValue . '.help', [], '') : '',
                'selected' => in_array($optionValue, $selected, true),
                'id' => $id . '-' . preg_replace('/[^a-z0-9]+/i', '-', $optionValue),
            ];
            $last = array_key_last($options);
            $options[$last]['describedBy'] = $options[$last]['help'] === '' ? '' : $options[$last]['id'] . '-help';
        }
        $help = $this->t('field.' . $field['label'] . '.help', $field['args'], '');
        $preview = '';
        if ($field['type'] === 'file' && is_string($value) && $value !== '' && $problem === null) {
            try {
                $preview = (string)$this->resourceFactory->getFileObjectFromCombinedIdentifier($value)?->getPublicUrl();
            } catch (\Throwable) {
            }
        }

        return [
            ...$field,
            'id' => $id,
            'name' => 'data[' . $field['key'] . ']',
            'label' => $this->t('field.' . $field['label'] . '.label', $field['args']),
            'subheading' => $field['sub'] === '' ? '' : $this->t('sub.' . $field['sub']),
            'subintro' => $field['sub'] === '' ? '' : $this->t('sub.' . $field['sub'] . '.intro', [], ''),
            'help' => $help,
            'value' => is_array($value) ? implode("\n", $value) : $value,
            'options' => $options,
            'problem' => $problem === null ? '' : $this->t('error.' . $problem['id'], $problem['args']),
            'gap' => $gap,
            'max' => $field['max'] ?: 5000,
            'inputType' => match ($field['type']) {
                'int' => 'number',
                'file' => 'text',
                default => $field['type'],
            },
            'preview' => $preview,
            'describedBy' => trim(($help === '' ? '' : $id . '-help ') . ($problem === null ? '' : $id . '-error')),
        ];
    }

    /**
     * What the selects and checkboxes offer: source => value => label.
     *
     * @param array<string, Value> $current
     *
     * @return array<string, array<array-key, string>>
     */
    private function choices(Site $site, array $current): array
    {
        $lists = [];
        foreach (Cast::list($this->directory->lists($site)->value) as $list) {
            $lists[(string)$list->id] = $this->t('choice.list', ['name' => $list->name, 'count' => $list->contacts]);
        }
        $pageUids = [];
        foreach ($current as $key => $value) {
            // A chosen list that Brevo no longer names stays visible, so saving does not drop it silently.
            if (is_array($value) && str_ends_with($key, 'ListIds')) {
                foreach ($value as $id) {
                    $lists[$id] ??= $this->t('choice.list.unknown', ['id' => $id]);
                }
            }
            if (is_int($value) && (str_ends_with($key, 'Pid') || str_starts_with($key, 'signup.pages.'))) {
                $pageUids[] = $value;
            }
        }
        $senders = ['0' => $this->t('choice.none')];
        foreach (Cast::list($this->directory->senders($site)->value) as $sender) {
            $senders[(string)$sender->id] = $this->t($sender->active ? 'choice.sender' : 'choice.sender.inactive', ['name' => $sender->name, 'email' => $sender->email]);
        }
        $senderId = Cast::string($current['brevo.senderId'] ?? '0');
        $senders[$senderId] ??= $this->t('choice.sender.unknown', ['id' => $senderId]);
        $settings = $site->getSettings();
        $sitePreset = Cast::string($settings->has('desiderio.shadcn.preset') ? $settings->get('desiderio.shadcn.preset') : '') ?: DesignData::DEFAULT_PRESET;
        $presets = ['' => $this->t('choice.preset.site', ['preset' => $sitePreset])];
        foreach ($this->tokens->presets() as $preset) {
            $presets[$preset] = $preset;
        }
        $services = ['' => $this->t('choice.service.none')];
        foreach ($this->clientTests as $service) {
            // The fixture answers in dry run by itself and is nothing to choose.
            if ($service->getIdentifier() !== FixtureService::IDENTIFIER) {
                $services[$service->getIdentifier()] = $this->reference($service->getLabel());
            }
        }
        $enum = fn(string $prefix, array $cases): array => array_combine(
            array_map(static fn(\BackedEnum $case): string => (string)$case->value, $cases),
            array_map(fn(\BackedEnum $case): string => $this->t($prefix . $case->value), $cases),
        );

        return [
            'transport' => $enum('option.transport.', TransportName::cases()),
            'tracking' => $enum('option.tracking.', TrackingDecision::cases()),
            'colorScheme' => $enum('option.colorScheme.', ColorScheme::cases()),
            'profiles' => array_combine(
                array_map(static fn(LawProfile $profile): string => $profile->value, LawProfile::cases()),
                array_map(fn(LawProfile $profile): string => $this->reference($profile->label()), LawProfile::cases()),
            ),
            'lists' => $lists,
            'senders' => $senders,
            'presets' => $presets,
            'services' => $services,
            'pages' => $this->pageChoices($site, $pageUids),
        ];
    }

    /**
     * The site's pages down to the third level, and whatever is chosen now.
     *
     * @param list<int> $chosen
     *
     * @return array<array-key, string>
     */
    private function pageChoices(Site $site, array $chosen): array
    {
        $choices = ['0' => $this->t('choice.page.none')];
        $query = fn(array $where): array => $this->connectionPool->getConnectionForTable('pages')
            ->select(['uid', 'pid', 'title'], 'pages', [...$where, 'deleted' => 0, 'sys_language_uid' => 0], [], ['sorting' => 'ASC'])
            ->fetchAllAssociative();
        $walk = function (int $parent, int $depth) use (&$walk, &$choices, $query): void {
            foreach ($query(['pid' => $parent]) as $page) {
                if (count($choices) > self::PAGE_LIMIT) {
                    return;
                }
                $uid = Cast::int($page['uid']);
                $choices[(string)$uid] = str_repeat('– ', $depth - 1) . Cast::string($page['title']) . ' [' . $uid . ']';
                if ($depth < self::PAGE_DEPTH) {
                    $walk($uid, $depth + 1);
                }
            }
        };
        $walk($site->getRootPageId(), 1);
        foreach (array_filter($chosen) as $uid) {
            if (!isset($choices[(string)$uid])) {
                $page = $query(['uid' => $uid])[0] ?? null;
                $choices[(string)$uid] = $page === null ? $this->t('choice.page.unknown', ['id' => $uid]) : Cast::string($page['title']) . ' [' . $uid . ']';
            }
        }

        return $choices;
    }

    /**
     * The chosen sender and what Brevo says about its domain.
     *
     * @return array{chosen: bool, name: string, active: bool, domain: string, known: bool, authenticated: bool, verified: bool}
     */
    private function senderState(Site $site, MasterData $data): array
    {
        $state = ['chosen' => false, 'name' => '', 'active' => false, 'domain' => '', 'known' => false, 'authenticated' => false, 'verified' => false];
        foreach (Cast::list($this->directory->senders($site)->value) as $sender) {
            if ($sender->id !== $data->senderId) {
                continue;
            }
            $state = [...$state, 'chosen' => true, 'name' => $sender->name . ' <' . $sender->email . '>', 'active' => $sender->active, 'domain' => $sender->domain()];
            foreach (Cast::list($this->directory->domains($site)->value) as $domain) {
                if (strtolower($domain->name) === $sender->domain()) {
                    $state = [...$state, 'known' => true, 'authenticated' => $domain->authenticated, 'verified' => $domain->verified];
                }
            }
        }

        return $state;
    }

    /**
     * Per language: the version of the consent text a visitor agrees to today, and since when records carry it.
     *
     * @return list<array{language: string, hash: string, since: string}>
     */
    private function consentVersions(Site $site): array
    {
        $versions = [];
        $seen = [];
        foreach ($site->getLanguages() as $language) {
            $code = strtolower($language->getLocale()->getLanguageCode());
            if (isset($seen[$code])) {
                continue;
            }
            $seen[$code] = true;
            $hash = hash('sha256', $this->consentTexts->forLanguage($site, $language->getLanguageId())->consent);
            $query = $this->connectionPool->getQueryBuilderForTable('tx_webconnewsletter_consent');
            $since = Cast::int($query->selectLiteral('MIN(requested_at)')->from('tx_webconnewsletter_consent')->where(
                $query->expr()->eq('site_identifier', $query->createNamedParameter($site->getIdentifier())),
                $query->expr()->eq('consent_text_hash', $query->createNamedParameter($hash)),
            )->executeQuery()->fetchOne());
            $versions[] = ['language' => $language->getTitle(), 'hash' => substr($hash, 0, 12), 'since' => $since > 0 ? date('Y-m-d', $since) : ''];
        }

        return $versions;
    }

    /**
     * @return list<array{kind: string, title: string, where: string, lists: string, state: string, ready: bool}>
     */
    private function forms(Site $site, MasterData $data, bool $live): array
    {
        $known = array_column(Cast::list($this->directory->lists($site)->value), 'name', 'id');
        $templateMissing = $live && array_any(array_keys(MasterDataForm::languages($site)), static fn(string $code): bool => $data->signup->templateId($code) === 0);
        $forms = [];
        foreach ($this->formProviders as $provider) {
            foreach ($provider->forms($site) as $form) {
                $listIds = $form['listIds'] ?: $data->signup->listIds;
                $state = match (true) {
                    $form['conflict'] => 'twice',
                    $listIds === [] || ($known !== [] && array_diff($listIds, array_keys($known)) !== []) => 'listMissing',
                    $templateMissing => 'noTemplate',
                    default => 'ready',
                };
                $forms[] = [
                    'kind' => $this->reference($form['kind']),
                    'title' => $form['title'],
                    'where' => $form['where'] === '' ? '' : $this->t('forms.page', ['id' => $form['where']]),
                    'lists' => $form['listIds'] === []
                        ? $this->t('forms.defaultList')
                        : implode(', ', array_map(static fn(int $id): string => Cast::string($known[$id] ?? $id), $form['listIds'])),
                    'state' => $this->t('forms.state.' . $state),
                    'ready' => $state === 'ready',
                ];
            }
        }

        return $forms;
    }

    /**
     * @return array{uid: int, email: string, requested: string, state: string, code: string, again: bool}
     */
    private function requestView(ConsentRecord $record): array
    {
        $code = $record->errorCode;
        $state = match (true) {
            $record->delivery === DeliveryState::Queued => $this->reference('webcon_newsletter.signup:delivery.queued', ['time' => $record->nextAttemptAt?->format('Y-m-d H:i') ?? '–']),
            $record->delivery === DeliveryState::GaveUp => $this->reference('webcon_newsletter.signup:delivery.gaveUp', ['count' => $record->attempts]),
            $record->state === ConsentState::Confirmed => $this->reference('webcon_newsletter.signup:confirmed.unverified'),
            default => $code === null ? $record->state->value : $this->reference($code->editorLabel()),
        };
        $open = [DeliveryState::Queued, DeliveryState::GaveUp];

        return [
            'uid' => $record->uid,
            'email' => $record->email,
            'requested' => $record->requestedAt?->format('Y-m-d H:i') ?? '',
            'state' => $state,
            'code' => $code === null ? '' : $code->value,
            // As RequestSender::sendAgain() decides.
            'again' => $record->email !== '' && ($record->state === ConsentState::Failed
                || (in_array($record->state, [ConsentState::Requested, ConsentState::Withdrawn], true) && in_array($record->delivery, $open, true))),
        ];
    }

    private function docHeader(ModuleTemplate $view, Site $site): void
    {
        $sites = $this->sites->available();
        if (count($sites) > 1) {
            $menu = $this->componentFactory->createMenu()->setIdentifier('newsletter-site')->setLabel($this->t('site'));
            foreach ($sites as $candidate) {
                $menu->addMenuItem($this->componentFactory->createMenuItem()
                    ->setTitle(Cast::string($candidate->getConfiguration()['websiteTitle'] ?? '') ?: $candidate->getIdentifier())
                    ->setHref((string)$this->uriBuilder->buildUriFromRoute(self::MODULE, ['site' => $candidate->getIdentifier()]))
                    ->setActive($candidate->getIdentifier() === $site->getIdentifier()));
            }
            $view->getDocHeaderComponent()->getMenuRegistry()->addMenu($menu);
        }
        $view->addButtonToButtonBar($this->componentFactory->createSaveButton(self::FORM_ID)->setName('action')->setValue('save'), ButtonBar::BUTTON_POSITION_LEFT, 1);
    }

    private function back(Site $site, string $anchor = ''): ResponseInterface
    {
        $uri = $this->uriBuilder->buildUriFromRoute(self::MODULE, ['site' => $site->getIdentifier()]);

        return new RedirectResponse($anchor === '' ? $uri : $uri->withFragment($anchor), 303);
    }

    /**
     * @param DirectoryRead<mixed> $read
     */
    private function failure(DirectoryRead $read): string
    {
        return $read->error === null ? $this->t('flash.noAnswer') : $this->reference($read->error->label(), $read->error->arguments());
    }

    /**
     * A label of this module.
     *
     * @param array<string|int, string|int> $arguments
     */
    private function t(string $id, array $arguments = [], ?string $default = null): string
    {
        return (string)($this->lang?->translate($id, self::DOMAIN, $arguments, $default) ?? $id);
    }

    /**
     * A label by its reference: "webcon_newsletter.domain:law.de".
     *
     * @param array<string|int, string|int> $arguments
     */
    private function reference(string $reference, array $arguments = []): string
    {
        [$domain, $id] = array_pad(explode(':', $reference, 2), 2, '');

        return $id === '' ? $reference : (string)($this->lang?->translate($id, $domain, $arguments) ?? $reference);
    }
}
