<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend\Wizard;

use TYPO3\CMS\Backend\Routing\UriBuilder;
use Webconsulting\WebconNewsletter\Backend\Controller\IssueController;
use Webconsulting\WebconNewsletter\Backend\Controller\MasterDataController;
use Webconsulting\WebconNewsletter\Backend\Labels;
use Webconsulting\WebconNewsletter\Contract\HandoverServiceInterface;
use Webconsulting\WebconNewsletter\Contract\PreflightRunnerInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightReport;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Dto\TestResult;
use Webconsulting\WebconNewsletter\Domain\Enum\CheckState;
use Webconsulting\WebconNewsletter\Domain\Enum\FixTarget;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportReason;
use Webconsulting\WebconNewsletter\Domain\Exception\NewsletterException;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Repository\IssueRepository;
use Webconsulting\WebconNewsletter\Support\Cast;
use Webconsulting\WebconNewsletter\Transport\DryRunTransport;
use Webconsulting\WebconNewsletter\Transport\SingleTestMail;

/** Step 6: the checks before the hand-over, and the test mail. */
readonly class ChecksStep implements StepInterface
{
    private const string L = 'webcon_newsletter.wizard:step6.';
    public const int MAX_ADDRESSES = 5;
    public const string DEMO_ADDRESS = 'test@example.org';

    public function __construct(
        private IssueRepository $issues,
        private PreflightRunnerInterface $preflight,
        private HandoverServiceInterface $handover,
        private UriBuilder $uriBuilder,
        private Labels $labels,
        private SingleTestMail $proof,
    ) {}

    public function number(): int
    {
        return 6;
    }

    public function isComplete(WizardContext $context): bool
    {
        return $context->issue !== null;
    }

    public function view(WizardContext $context, array $input): array
    {
        $issue = $context->issue();
        $proofAddress = $this->proof->address($issue);
        $locked = $context->transport->reason === TransportReason::Locked;
        $default = $context->masterData->testAddresses !== []
            ? $context->masterData->testAddresses
            : array_filter([Cast::string($GLOBALS['BE_USER']->user['email'] ?? '')]);

        return [
            ...$this->report($context, $issue),
            'proofUpload' => $this->proof->provider() === 'Brevo' && (string)getenv('WEBCON_NEWSLETTER_PROOF_UPLOADER') !== '',
            'proofProvider' => $this->proof->provider(),
            'proofAddress' => $proofAddress,
            'proofReady' => $proofAddress !== '' && $this->proof->ready(),
            'addresses' => $locked ? self::DEMO_ADDRESS : Cast::string($input['addresses'] ?? implode(', ', array_slice($default, 0, self::MAX_ADDRESSES))),
            'locked' => $locked,
            'dryRun' => !$context->transport->isLive(),
            'caught' => DryRunTransport::mailIsCaughtLocally(),
            'maxAddresses' => self::MAX_ADDRESSES,
            'testedAt' => $issue->isTested() ? $this->labels->date($issue->testSentAt, true) : '',
            'testResult' => $input['testResult'] ?? null,
        ];
    }

    public function handle(WizardContext $context, string $action, string $argument, array $input): StepResult
    {
        $issue = $context->issue();
        $result = new StepResult($issue);
        if ($action === 'recheck') {
            $result->stay = true;
            $result->focus = 'checks';
            $result->notice(StepResult::OK, $this->labels->get(self::L . 'rechecked'));

            return $result;
        }
        if ($action === 'sendProof') {
            $result->stay = true;
            $result->focus = 'proof';
            $address = $this->proof->address($issue);
            if ($address !== '' && ($input['confirmProof'] ?? null) !== $address) {
                $result->notice(StepResult::WARNING, $this->labels->get(self::L . 'proof.required', ['address' => $address]));

                return $result;
            }
            $status = $this->proof->send($issue);
            $result->notice(
                $status === 'sent' ? StepResult::OK : StepResult::ERROR,
                $this->labels->get(self::L . 'proof.' . $status, ['address' => $address, 'provider' => $this->proof->provider()]),
            );

            return $result;
        }
        if ($action !== 'sendTest') {
            return $result;
        }
        $result->stay = true;
        $result->focus = 'test-result';
        $addresses = $context->transport->reason === TransportReason::Locked
            ? [self::DEMO_ADDRESS]
            : Cast::strings(preg_split('/[\s,;]+/', Cast::string($input['addresses'] ?? '')) ?: []);
        try {
            $answer = $this->handover->sendTest($issue, $addresses, $context->user);
            $result->once = ['testResult' => $this->answer($answer)];
        } catch (NewsletterException $exception) {
            $result->focus = 'addresses';
            $result->error('addresses', $this->labels->get($exception->label(), $exception->arguments()) ?: $exception->getMessage());
            $result->once = ['testResult' => null];
        }
        $result->issue = $this->issues->find($issue->uid) ?? $issue;

        return $result;
    }

    /**
     * The checks as the templates of step 6 and step 7 show them.
     *
     * @return array<string, mixed>
     */
    public function report(WizardContext $context, Issue $issue): array
    {
        try {
            $report = $this->preflight->run($issue);
        } catch (\Throwable $exception) {
            return ['checksFailed' => $exception->getMessage(), 'blocked' => true, 'groups' => [], 'blocking' => []];
        }
        $groups = [];
        foreach ([CheckState::Blocking, CheckState::Warning, CheckState::Passed] as $state) {
            $rows = array_map(fn(PreflightResult $check): array => $this->row($context, $issue, $check), $report->withState($state));
            if ($rows !== []) {
                $groups[] = [
                    'state' => $state->value,
                    'heading' => $this->labels->get(self::L . 'group.' . $state->value, ['count' => count($rows)]),
                    'rows' => $rows,
                ];
            }
        }

        return [
            'checksFailed' => '',
            'groups' => $groups,
            'blocked' => $report->isBlocked(),
            'blocking' => array_map(fn(PreflightResult $check): array => $this->row($context, $issue, $check), $report->blocking()),
            'summary' => $this->summary($report),
            'checkedAt' => $this->labels->date($report->checkedAt, true),
        ];
    }

    private function summary(PreflightReport $report): string
    {
        return $this->labels->get(self::L . 'summary', [
            'blocking' => count($report->blocking()),
            'warnings' => count($report->warnings()),
            'passed' => count($report->withState(CheckState::Passed)),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(WizardContext $context, Issue $issue, PreflightResult $check): array
    {
        return [
            'id' => 'check-' . $check->check,
            'state' => $check->state->value,
            'stateLabel' => $this->labels->get($check->state->label()),
            'message' => $this->labels->get($check->message, $check->arguments) ?: $check->message,
            'details' => $check->details,
            'fix' => $this->fix($context, $issue, $check->fix),
        ];
    }

    /**
     * @return array{href: string, label: string}|null
     */
    private function fix(WizardContext $context, Issue $issue, FixTarget $target): ?array
    {
        $site = $context->site->getIdentifier();
        $step = $target->step();
        if ($step !== null) {
            return $step === $this->number() ? null : [
                'href' => (string)$this->uriBuilder->buildUriFromRoute(IssueController::MODULE . '.wizard', ['site' => $site, 'issue' => $issue->uid, 'step' => $step]),
                'label' => $this->labels->get(self::L . 'fix.step', ['step' => $step, 'name' => $this->labels->get('webcon_newsletter.wizard:steps.' . $step)]),
            ];
        }
        $group = $target->masterDataGroup();
        if ($group !== null) {
            return [
                'href' => $this->uriBuilder->buildUriFromRoute(MasterDataController::MODULE, ['site' => $site]) . '#group-' . $group,
                'label' => $this->labels->get(self::L . 'fix.masterdata'),
            ];
        }
        if ($target === FixTarget::SiteConfiguration) {
            return ['href' => (string)$this->uriBuilder->buildUriFromRoute('site_configuration'), 'label' => $this->labels->get(self::L . 'fix.site')];
        }

        return null;
    }

    /**
     * Brevo's answer, one line per address. Shown once, never stored.
     *
     * @return array{rows: list<array{address: string, state: string, text: string}>, success: bool, dryRun: bool, heading: string}
     */
    private function answer(TestResult $answer): array
    {
        // A dry run mails the test to a catcher on this machine if there is one, else it only records it.
        $dry = DryRunTransport::mailIsCaughtLocally() ? 'caught' : 'recorded';
        $rows = [];
        foreach (['sent' => $answer->sent, 'blocked' => $answer->blocked, 'unknown' => $answer->unknown, 'withoutList' => $answer->withoutList] as $kind => $addresses) {
            foreach ($addresses as $address) {
                $rows[] = [
                    'address' => $address,
                    'state' => $kind === 'sent' ? 'passed' : 'blocking',
                    'text' => $this->labels->get(self::L . 'test.' . ($kind === 'sent' && $answer->dryRun ? $dry : $kind)),
                ];
            }
        }

        return [
            'rows' => $rows,
            'success' => $answer->isSuccess(),
            'dryRun' => $answer->dryRun,
            'heading' => $this->labels->get(self::L . 'test.result.' . ($answer->dryRun ? ($dry === 'caught' ? 'caught' : 'dryRun') : ($answer->isSuccess() ? 'sent' : 'partly'))),
        ];
    }
}
