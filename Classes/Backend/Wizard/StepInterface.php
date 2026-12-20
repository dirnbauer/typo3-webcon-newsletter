<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend\Wizard;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/** One step of the wizard. */
#[AutoconfigureTag('webcon_newsletter.wizard_step')]
interface StepInterface
{
    /** 1 to 7. */
    public function number(): int;

    /** Everything the step needs is there, so the next one can be opened. Cheap: asked for every page. */
    public function isComplete(WizardContext $context): bool;

    /**
     * The variables of the step's template.
     *
     * @param array<string, mixed> $input what the editor sent when the page is shown again after an error, else empty
     *
     * @return array<string, mixed>
     */
    public function view(WizardContext $context, array $input): array;

    /**
     * "save" stores what can be stored and names what is wrong; the controller decides where to go.
     * Every other action is the step's own.
     *
     * @param array<string, mixed> $input
     */
    public function handle(WizardContext $context, string $action, string $argument, array $input): StepResult;
}
