<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup\Powermail;

use In2code\Powermail\Events\FormControllerInitializeObjectEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * A form that only collects sign-ups leaves one record: the consent. Powermail can switch its storage
 * and its mails off for a whole site only, so this does it for the one plugin.
 */
final readonly class SignupOnly
{
    #[AsEventListener('webcon-newsletter/powermail-signup-only')]
    public function __invoke(FormControllerInitializeObjectEvent $event): void
    {
        $settings = $event->getSettings();
        $main = $settings['main'] ?? [];
        // With Powermail's own opt-in no sign-up is made. Then the copy is all there is.
        if (!is_array($main) || empty($main['newsletter']) || empty($main['newsletterOnly']) || !empty($main['optin'])) {
            return;
        }
        foreach (['db', 'receiver', 'sender'] as $part) {
            $settings[$part] = [...(is_array($settings[$part] ?? null) ? $settings[$part] : []), 'enable' => '0'];
        }
        $event->setSettings($settings);
    }
}
