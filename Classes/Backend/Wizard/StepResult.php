<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend\Wizard;

use Webconsulting\WebconNewsletter\Domain\Model\Issue;

/** What a step did with a request. */
final class StepResult
{
    public const string OK = 'ok';
    public const string INFO = 'info';
    public const string WARNING = 'warning';
    public const string ERROR = 'error';

    /** @var list<array{field: string, message: string}> errors that keep the editor from going on */
    public array $errors = [];

    /** @var list<array{severity: string, message: string}> */
    public array $notices = [];

    /** Id of the element that takes the focus on the next page. */
    public string $focus = '';

    /** @var array<string, mixed> shown once on this page, such as the answer to a test mail */
    public array $once = [];

    /** Stay on this step even after "Next". */
    public bool $stay = false;

    /** Leave the wizard for the detail screen: the issue is with Brevo now. */
    public bool $toDetail = false;

    public function __construct(
        public ?Issue $issue,
    ) {}

    public function error(string $field, string $message): void
    {
        $this->errors[] = ['field' => $field, 'message' => $message];
    }

    public function notice(string $severity, string $message): void
    {
        $this->notices[] = ['severity' => $severity, 'message' => $message];
    }
}
