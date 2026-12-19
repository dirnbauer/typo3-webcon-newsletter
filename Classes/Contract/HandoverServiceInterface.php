<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Contract;

use Webconsulting\WebconNewsletter\Domain\Dto\TestResult;
use Webconsulting\WebconNewsletter\Domain\Exception\HandoverRefusedException;
use Webconsulting\WebconNewsletter\Domain\Exception\TransportException;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;

/**
 * Approval and everything that reaches Brevo. The caller checks the permissions ("approve",
 * "handover"); the service checks the issue. Each method returns the issue as it is afterwards.
 *
 * A TransportException has already been logged and stored in the issue: read the issue again and
 * show its state.
 */
interface HandoverServiceInterface
{
    /** The earliest moment an issue can be sent. */
    public const int MINUTES_AHEAD = 15;

    /** Why this user cannot approve the issue now, as label reference, or null. Runs no checks. */
    public function approvalProblem(Issue $issue, int $user): ?string;

    /**
     * Runs the checks and stores the snapshot, its hash, the user and the time.
     *
     * @throws HandoverRefusedException blocking checks, or the last editor approves with "four eyes" on
     */
    public function approve(Issue $issue, int $user): Issue;

    /**
     * Creates or updates the campaign as a draft and calls Brevo's test send.
     *
     * @param list<string> $addresses at most five
     *
     * @throws HandoverRefusedException
     * @throws TransportException
     */
    public function sendTest(Issue $issue, array $addresses, int $user): TestResult;

    /**
     * Creates the campaign as a draft in Brevo, or updates the one the issue already has.
     *
     * @throws HandoverRefusedException
     * @throws TransportException
     */
    public function handOver(Issue $issue, int $user): Issue;

    /**
     * Schedules a handed-over issue for its send date.
     *
     * @throws HandoverRefusedException
     * @throws TransportException
     */
    public function schedule(Issue $issue, int $user): Issue;

    /**
     * Back to a draft in Brevo.
     *
     * @throws HandoverRefusedException
     * @throws TransportException
     */
    public function cancelSchedule(Issue $issue, int $user): Issue;

    /**
     * "Look in Brevo" for an issue in the state "unknown" or "handing_over".
     *
     * @throws TransportException
     */
    public function lookUp(Issue $issue, int $user): Issue;

    /**
     * Reads state and statistics. For the scheduled command, never on page view.
     *
     * @throws TransportException
     */
    public function synchronise(Issue $issue): Issue;

    /** The campaign in Brevo's own interface, or null in the dry run and without a campaign. */
    public function campaignUrl(Issue $issue): ?string;
}
