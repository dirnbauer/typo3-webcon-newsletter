<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup\Powermail;

use In2code\Powermail\Finisher\AbstractFinisher;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use TYPO3\CMS\Core\Http\PropagateResponseException;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Powermail builds its finishers itself, so this one only hands over to a service. It answers with a
 * redirect as Powermail's own RedirectFinisher does: with an exception.
 */
#[Exclude]
final class NewsletterFinisher extends AbstractFinisher
{
    public function subscribeFinisher(): void
    {
        $response = GeneralUtility::makeInstance(FormSignup::class)->submit(
            $this->getMail(),
            PluginOptions::fromFlexForm($this->contentObject->data['pi_flexform'] ?? ''),
            $this->contentObject->getRequest(),
            $this->isFormSubmitted(),
        );
        if ($response !== null) {
            throw new PropagateResponseException($response, 1766190001);
        }
    }
}
