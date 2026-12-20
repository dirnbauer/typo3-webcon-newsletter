<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup\Powermail;

use In2code\Powermail\Domain\Model\Answer;
use In2code\Powermail\Domain\Model\Field;
use In2code\Powermail\Domain\Model\Mail;
use In2code\Powermail\Events\CustomValidatorEvent;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\CMS\Frontend\Page\PageInformation;
use Webconsulting\WebconNewsletter\Contract\SubscriptionServiceInterface;
use Webconsulting\WebconNewsletter\Domain\Dto\SubscriptionRequest;
use Webconsulting\WebconNewsletter\Domain\Enum\SignupSource;
use Webconsulting\WebconNewsletter\Domain\ErrorCode;
use Webconsulting\WebconNewsletter\Signup\Page\StatusPageResolver;
use Webconsulting\WebconNewsletter\Support\Cast;

/** Turns a submitted Powermail form into a sign-up, where the plugin says so. */
#[Autoconfigure(public: true)]
readonly class FormSignup
{
    private const int VALIDATION_EMAIL = 1;

    public function __construct(
        private SubscriptionServiceInterface $subscriptionService,
        private StatusPageResolver $statusPageResolver,
        private ConsentLabel $consentLabel,
        private LanguageServiceFactory $languageServiceFactory,
        private FlashMessageService $flashMessageService,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param bool $isSubmitted false on the first submit of a form with Powermail's own opt-in
     *
     * @return ResponseInterface|null null: no sign-up was asked for, Powermail goes on
     */
    public function submit(Mail $mail, PluginOptions $options, ServerRequestInterface $request, bool $isSubmitted): ?ResponseInterface
    {
        $site = $request->getAttribute('site');
        if (!$options->enabled || !$site instanceof Site) {
            return null;
        }
        $form = Cast::int($mail->getForm()?->getUid());
        if ($options->isConfiguredTwice()) {
            // Powermail calls its finishers again after its own confirmation. One line is enough.
            if (!$isSubmitted) {
                $this->logger->warning('Newsletter sign-up: Powermail\'s own double opt-in is on in form {form}, so nothing was sent to Brevo. Switch one of the two off.', ['form' => $form]);
            }

            return null;
        }
        if (!$isSubmitted || !$this->isWanted($mail, $options)) {
            return null;
        }
        $email = $this->email($mail, $options);
        if ($email === null) {
            $this->logger->error('Newsletter sign-up: form {form} has no field with the marker "{marker}" for the e-mail address.', ['form' => $form, 'marker' => $options->emailMarker]);

            return null;
        }

        $language = $request->getAttribute('language');
        $languageId = $language instanceof SiteLanguage ? $language->getLanguageId() : 0;
        $page = $request->getAttribute('frontend.page.information');
        $pageUid = $page instanceof PageInformation ? $page->getId() : 0;
        $params = $request->getAttribute('normalizedParams');
        $result = $this->subscriptionService->request(new SubscriptionRequest(
            site: $site,
            email: $email,
            source: SignupSource::Powermail,
            sourceReference: (string)$form,
            pageUid: $pageUid,
            languageId: $languageId,
            consentText: $this->consentLabel->of($mail, $options->consentMarker),
            listIds: $options->listId > 0 ? [$options->listId] : [],
            clientAddress: $params instanceof NormalizedParams ? $params->getRemoteAddress() : '',
        ));
        if ($result->statusPage !== null) {
            return new RedirectResponse($this->statusPageResolver->uri($site, $languageId, $result->statusPage), 303);
        }

        // Brevo refused the address after Powermail had accepted the form: back to the form, with the reason.
        $this->flashMessageService->getMessageQueueByIdentifier('extbase.flashmessages.tx_powermail_pi1')->enqueue(
            new FlashMessage($this->message($result->errorCode ?? ErrorCode::AddressRefused, $request), '', ContextualFeedbackSeverity::ERROR, true),
        );

        return new RedirectResponse($site->getRouter()->generateUri($pageUid, ['_language' => $languageId]), 303);
    }

    /** A wrong address is shown at its field, also where the form itself accepts any text. */
    #[AsEventListener('webcon-newsletter/powermail-address')]
    public function validateAddress(CustomValidatorEvent $event): void
    {
        $request = $event->getCustomValidator()->getRequest();
        $content = $request?->getAttribute('currentContentObject');
        if ($request === null || !$content instanceof ContentObjectRenderer) {
            return;
        }
        $options = PluginOptions::fromFlexForm($content->data['pi_flexform'] ?? '');
        $mail = $event->getMail();
        if (!$options->isActive() || !$this->isWanted($mail, $options)) {
            return;
        }
        $field = $this->answer($mail, $options->emailMarker)?->getField();
        $email = (string)$this->email($mail, $options);
        if (!$field instanceof Field || GeneralUtility::validEmail($email)) {
            return;
        }
        // Powermail names an empty mandatory field and a wrong address in an e-mail field itself.
        $isNamed = $email === '' ? $field->isMandatory() : $field->getValidation() === self::VALIDATION_EMAIL;
        if (!$isNamed) {
            $event->getCustomValidator()->setErrorAndMessage($field, $this->message(ErrorCode::AddressInvalid, $request));
        }
    }

    private function isWanted(Mail $mail, PluginOptions $options): bool
    {
        return $options->consentMarker === '' || $this->consentLabel->isTicked($this->answer($mail, $options->consentMarker));
    }

    /** Null: the form has no such field. */
    private function email(Mail $mail, PluginOptions $options): ?string
    {
        $value = $this->answer($mail, $options->emailMarker)?->getValue();

        return is_string($value) ? trim($value) : null;
    }

    private function answer(Mail $mail, string $marker): ?Answer
    {
        $answer = $mail->getAnswersByFieldMarker()[$marker] ?? null;

        return $answer instanceof Answer ? $answer : null;
    }

    private function message(ErrorCode $code, ServerRequestInterface $request): string
    {
        $language = $request->getAttribute('language');

        return ($language instanceof SiteLanguage ? $this->languageServiceFactory->createFromSiteLanguage($language) : $this->languageServiceFactory->create('en'))
            ->sL($code->visitorLabel());
    }
}
