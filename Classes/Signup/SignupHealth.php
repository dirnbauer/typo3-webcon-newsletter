<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup;

use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Configuration\MasterDataFactory;
use Webconsulting\WebconNewsletter\Contract\TransportFactoryInterface;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportReason;
use Webconsulting\WebconNewsletter\Domain\ErrorCode;

/** Whether a site can take sign-ups: for the banner of the modules and the system status report. */
readonly class SignupHealth
{
    public function __construct(
        private TransportFactoryInterface $transportFactory,
        private MasterDataFactory $masterDataFactory,
        private RequestSender $sender,
        private SignupLog $log,
    ) {}

    /**
     * Configuration errors that can be seen without a call to Brevo, and the last one it reported.
     *
     * @return list<ErrorCode>
     */
    public function errors(Site $site): array
    {
        $decision = $this->transportFactory->decide($site);
        $errors = [];
        if ($decision->reason === TransportReason::KeyMissing) {
            $errors[] = ErrorCode::KeyMissingOrRefused;
        }
        if ($decision->isLive()) {
            if ($this->masterDataFactory->forSite($site)->signup->listIds === []) {
                $errors[] = ErrorCode::ListMissing;
            }
            foreach ($site->getLanguages() as $language) {
                if ($this->sender->templateId($site, $language->getLanguageId()) === 0) {
                    $errors[] = ErrorCode::TemplateMissing;
                    break;
                }
            }
            $reported = $this->log->broken($site->getIdentifier());
            if ($reported !== null) {
                $errors[] = $reported;
            }
        }

        return array_values(array_unique($errors, SORT_REGULAR));
    }
}
