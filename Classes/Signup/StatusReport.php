<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup;

use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Reports\Status;
use TYPO3\CMS\Reports\StatusProviderInterface;
use Webconsulting\WebconNewsletter\Contract\TransportFactoryInterface;
use Webconsulting\WebconNewsletter\Domain\ErrorCode;

/** The sign-up in the system status report: configuration, last accepted request, waiting and failed ones. */
readonly class StatusReport implements StatusProviderInterface
{
    private const string LABELS = 'webcon_newsletter.signup:report.';

    public function __construct(
        private SiteFinder $siteFinder,
        private SignupHealth $health,
        private ConsentRepository $repository,
        private TransportFactoryInterface $transportFactory,
        private LanguageServiceFactory $languageServiceFactory,
    ) {}

    public function getLabel(): string
    {
        return self::LABELS . 'title';
    }

    /**
     * @return array<string, Status>
     */
    public function getStatus(): array
    {
        $statuses = [];
        foreach ($this->siteFinder->getAllSites() as $site) {
            if (in_array('webconsulting/webcon-newsletter', $site->getSets(), true)) {
                $statuses[$site->getIdentifier()] = $this->forSite($site);
            }
        }

        return $statuses;
    }

    private function forSite(Site $site): Status
    {
        $language = $this->language();
        $errors = $this->health->errors($site);
        $failed = $this->repository->countFailed($site->getIdentifier());
        $queued = $this->repository->countQueued($site->getIdentifier());
        $last = $this->repository->lastAcceptedAt($site->getIdentifier());
        $lines = array_map(static fn(ErrorCode $error): string => $error->value . ': ' . $language->sL($error->editorLabel()), $errors);
        $lines[] = $last === null
            ? $language->sL(self::LABELS . 'last.none')
            : $this->translate($language, 'last', ['date' => $last->format('Y-m-d H:i')]);
        $lines[] = $this->translate($language, 'queued', ['count' => $queued]);
        $lines[] = $this->translate($language, 'failed', ['count' => $failed]);
        $value = match (true) {
            $errors !== [] => 'broken',
            $this->transportFactory->decide($site)->isLive() => 'ready',
            default => 'dryrun',
        };

        return new Status(
            $this->translate($language, 'site', ['site' => $site->getIdentifier()]),
            $language->sL(self::LABELS . $value),
            implode('<br>', array_map(htmlspecialchars(...), $lines)),
            match (true) {
                $errors !== [] => ContextualFeedbackSeverity::ERROR,
                $failed > 0 => ContextualFeedbackSeverity::WARNING,
                default => ContextualFeedbackSeverity::OK,
            },
        );
    }

    /**
     * @param array<string, int|string> $arguments
     */
    private function translate(LanguageService $language, string $id, array $arguments): string
    {
        return (string)$language->translate('report.' . $id, 'webcon_newsletter.signup', $arguments);
    }

    private function language(): LanguageService
    {
        $user = $GLOBALS['BE_USER'] ?? null;

        return $user instanceof BackendUserAuthentication
            ? $this->languageServiceFactory->createFromUserPreferences($user)
            : $this->languageServiceFactory->create('en');
    }
}
