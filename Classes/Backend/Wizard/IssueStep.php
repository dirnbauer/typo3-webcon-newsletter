<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Backend\Wizard;

use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Configuration\Richtext;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Webconsulting\WebconNewsletter\Backend\Labels;
use Webconsulting\WebconNewsletter\Configuration\TextPlaceholders;
use Webconsulting\WebconNewsletter\Contract\HandoverServiceInterface;
use Webconsulting\WebconNewsletter\Domain\Repository\IssueRepository;
use Webconsulting\WebconNewsletter\Domain\Repository\ItemRepository;
use Webconsulting\WebconNewsletter\Email\EmailDocumentFactory;
use Webconsulting\WebconNewsletter\Support\Cast;

/** Step 1: name, occasion, language, dates, subject, preheader and introduction. */
readonly class IssueStep implements StepInterface
{
    private const string L = 'webcon_newsletter.wizard:step1.';
    private const string INTRO_TAGS = '<p><br><b><strong><i><em><a><ul><ol><li>';
    public const int SUBJECT_ADVICE = 60;

    public function __construct(
        private IssueRepository $issues,
        private ItemRepository $items,
        private Labels $labels,
        private Richtext $richtext,
        private UriBuilder $uriBuilder,
    ) {}

    public function number(): int
    {
        return 1;
    }

    public function isComplete(WizardContext $context): bool
    {
        $issue = $context->issue;

        return $issue !== null && $issue->title !== '' && $issue->subject !== ''
            && ($issue->intro !== '' || $this->standardIntro($context, $context->language()) !== '');
    }

    public function view(WizardContext $context, array $input): array
    {
        $issue = $context->issue;
        $language = $context->language();
        $today = new \DateTimeImmutable('today');
        $values = [
            'title' => $issue->title ?? $this->defaultTitle($today, $language),
            'occasion' => $issue->occasion ?? '',
            'language' => $issue->languageId ?? $context->site->getDefaultLanguage()->getLanguageId(),
            'issue_date' => ($issue->issueDate ?? $today)->format('Y-m-d'),
            'send_at' => $issue?->sendAt?->format('Y-m-d\TH:i') ?? '',
            'subject' => $issue->subject ?? '',
            'preheader' => $issue->preheader ?? '',
            'intro' => $issue->intro ?? '',
        ];
        foreach ($values as $name => $value) {
            if (array_key_exists($name, $input)) {
                $values[$name] = Cast::string($input[$name]);
            }
        }
        $languages = [];
        foreach ($context->site->getLanguages() as $siteLanguage) {
            $languages[$siteLanguage->getLanguageId()] = $siteLanguage->getTitle();
        }
        $chosen = $this->languageOf($context, Cast::int($values['language'])) ?? $language;
        $standard = $this->standardIntro($context, $chosen, $values['occasion'], \DateTimeImmutable::createFromFormat('!Y-m-d', $values['issue_date']) ?: $today);

        return [
            'values' => $values,
            'languages' => $languages,
            'languageLocked' => $issue !== null && $this->items->findByIssue($issue->uid) !== [],
            'timeZone' => date_default_timezone_get(),
            'earliest' => (new \DateTimeImmutable('+' . HandoverServiceInterface::MINUTES_AHEAD . ' minutes'))->format('Y-m-d\TH:i'),
            'minutesAhead' => HandoverServiceInterface::MINUTES_AHEAD,
            'standardIntro' => $standard,
            'standardIntroLanguage' => $chosen->getTitle(),
            'subjectAdvice' => self::SUBJECT_ADVICE,
            'rteOptions' => $this->rteOptions($context, $chosen),
        ];
    }

    public function handle(WizardContext $context, string $action, string $argument, array $input): StepResult
    {
        $issue = $context->issue;
        $result = new StepResult($issue);
        $fields = [];
        $text = static fn(string $name): string => trim(Cast::string($input[$name] ?? ''));

        $title = $text('title');
        if ($title === '') {
            $result->error('title', $this->labels->get(self::L . 'error.titleEmpty'));
        } elseif (mb_strlen($title) > 120) {
            $result->error('title', $this->labels->get(self::L . 'error.tooLong', ['max' => 120, 'length' => mb_strlen($title)]));
        } elseif ($this->issues->isTitleTaken($context->site->getIdentifier(), $title, $issue->uid ?? 0)) {
            $result->error('title', $this->labels->get(self::L . 'error.titleTaken'));
        } else {
            $fields['title'] = $title;
        }

        $occasion = $text('occasion');
        if (mb_strlen($occasion) > 255) {
            $result->error('occasion', $this->labels->get(self::L . 'error.tooLong', ['max' => 255, 'length' => mb_strlen($occasion)]));
        } else {
            $fields['occasion'] = $occasion;
        }

        $language = $this->languageOf($context, Cast::int($input['language'] ?? ($issue->languageId ?? 0), -1));
        $hasItems = $issue !== null && $this->items->findByIssue($issue->uid) !== [];
        if ($language === null) {
            $result->error('language', $this->labels->get(self::L . 'error.language'));
            $language = $context->language();
        } elseif (!$hasItems) {
            $fields['sys_language_uid'] = $language->getLanguageId();
        } else {
            // The items were collected in the issue's language: it stays.
            $language = $context->language();
        }

        $issueDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $text('issue_date'));
        if ($issueDate === false) {
            $result->error('issue_date', $this->labels->get(self::L . 'error.issueDate'));
        } else {
            $fields['issue_date'] = $issueDate;
        }

        $sendAt = $text('send_at');
        if ($sendAt === '') {
            $fields['send_at'] = 0;
        } else {
            $moment = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', substr($sendAt, 0, 16));
            $unchanged = $moment !== false && $issue?->sendAt?->getTimestamp() === $moment->getTimestamp();
            if ($moment === false) {
                $result->error('send_at', $this->labels->get(self::L . 'error.sendAt'));
            } elseif (!$unchanged && $moment < new \DateTimeImmutable('+' . HandoverServiceInterface::MINUTES_AHEAD . ' minutes')) {
                $result->error('send_at', $this->labels->get(self::L . 'error.sendAtSoon', ['minutes' => HandoverServiceInterface::MINUTES_AHEAD]));
            } else {
                $fields['send_at'] = $moment;
            }
        }

        $subject = $text('subject');
        if ($subject === '' && isset($fields['title'])) {
            // The default: the name, and the occasion if there is one.
            $subject = mb_substr($fields['title'] . ($occasion !== '' ? ': ' . $occasion : ''), 0, 150);
        }
        // Without a name the subject has no default either: one message for the name is enough.
        if ($subject === '' && $title !== '') {
            $result->error('subject', $this->labels->get(self::L . 'error.subjectEmpty'));
        } elseif (mb_strlen($subject) > 150) {
            $result->error('subject', $this->labels->get(self::L . 'error.tooLong', ['max' => 150, 'length' => mb_strlen($subject)]));
        } else {
            $fields['subject'] = $subject;
        }

        $preheader = $text('preheader');
        if (mb_strlen($preheader) > 140) {
            $result->error('preheader', $this->labels->get(self::L . 'error.tooLong', ['max' => 140, 'length' => mb_strlen($preheader)]));
        } else {
            $fields['preheader'] = $preheader;
        }

        $intro = self::cleanIntro(Cast::string($input['intro'] ?? ''));
        $length = mb_strlen(EmailDocumentFactory::excerpt($intro, 100000));
        if ($length > 1500) {
            $result->error('intro', $this->labels->get(self::L . 'error.tooLong', ['max' => 1500, 'length' => $length]));
        } else {
            $fields['intro'] = $intro;
        }
        if ($intro === '' && $this->standardIntro($context, $language) === '') {
            $result->error('intro', $this->labels->get(self::L . 'error.noStandardText', ['language' => $language->getTitle()]));
        }

        if ($issue === null) {
            if (!isset($fields['title'])) {
                // Without a name there is nothing to find the issue by again.
                return $result;
            }
            $fields['preset'] = $context->masterData->design->preset;
            $result->issue = $this->issues->create($context->site->getIdentifier(), $context->storagePid, $fields, $context->user);

            return $result;
        }
        $result->issue = $this->issues->update($issue, $fields, $context->user);

        return $result;
    }

    /** The standard text of the master data, as it will read in this issue. Empty: there is none. */
    private function standardIntro(WizardContext $context, SiteLanguage $language, ?string $occasion = null, ?\DateTimeImmutable $date = null): string
    {
        $text = trim($context->masterData->textsFor($language->getLocale()->getLanguageCode())->intro);
        if ($text === '') {
            return '';
        }
        $date ??= $context->issue->issueDate ?? new \DateTimeImmutable('today');
        $formatter = new \IntlDateFormatter($language->getLocale()->getName(), \IntlDateFormatter::LONG, \IntlDateFormatter::NONE, $date->getTimezone());
        $siteName = trim($language->getWebsiteTitle()) ?: trim(Cast::string($context->site->getConfiguration()['websiteTitle'] ?? ''));

        return TextPlaceholders::fill($text, [
            'siteName' => $siteName ?: ($context->masterData->company->name ?: $context->site->getBase()->getHost()),
            'companyName' => $context->masterData->company->name,
            'occasion' => $occasion ?? ($context->issue->occasion ?? ''),
            'issueDate' => (string)$formatter->format($date),
        ]);
    }

    private function defaultTitle(\DateTimeImmutable $date, SiteLanguage $language): string
    {
        $formatter = new \IntlDateFormatter($language->getLocale()->getName(), \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, $date->getTimezone(), null, 'LLLL y');

        return 'Newsletter ' . $formatter->format($date);
    }

    private function languageOf(WizardContext $context, int $id): ?SiteLanguage
    {
        try {
            return $context->site->getLanguageById($id);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /** Bold, italic, links and lists: everything else an editor pasted goes. The renderer cleans again. */
    public static function cleanIntro(string $html): string
    {
        $html = strip_tags($html, self::INTRO_TAGS);
        $html = (string)preg_replace_callback('#<(/?)(\w+)([^>]*)>#', static function (array $match): string {
            $tag = strtolower($match[2]);
            if ($match[1] === '/' || $tag !== 'a') {
                return '<' . $match[1] . $tag . '>';
            }

            return preg_match('#\bhref\s*=\s*"((?:https?:|mailto:|t3:)[^"]*)"#i', $match[3], $href) === 1 ? '<a href="' . $href[1] . '">' : '<a>';
        }, $html);

        return trim(str_replace("\u{a0}", ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5))) === '' ? '' : trim($html);
    }

    /**
     * Options of the core's rich text element: its minimal preset with the five things the mail can show.
     *
     * @return array<string, mixed>
     */
    private function rteOptions(WizardContext $context, SiteLanguage $language): array
    {
        if (!ExtensionManagementUtility::isLoaded('rte_ckeditor')) {
            return [];
        }
        $pid = $context->issue->pid ?? $context->storagePid;
        $preset = $this->richtext->getConfiguration(IssueRepository::TABLE, 'intro', $pid, '', ['richtextConfiguration' => 'minimal']);
        $options = Cast::map(Cast::map($preset['editor'] ?? [])['config'] ?? []);
        $options['toolbar'] = ['items' => ['bold', 'italic', 'link', '|', 'bulletedList', 'numberedList', '|', 'undo', 'redo']];
        $options['customConfig'] = '';
        // The preset names its style sheet as EXT: path, which only FormEngine turns into an address.
        unset($options['contentsCss']);
        $options['label'] = $this->labels->get(self::L . 'intro');
        $options['language'] = ['ui' => substr($this->labels->locale(), 0, 2) ?: 'en', 'content' => $language->getLocale()->getLanguageCode()];
        $options['debug'] = false;
        foreach (Cast::map(Cast::map($preset['editor'] ?? [])['externalPlugins'] ?? []) as $name => $plugin) {
            $plugin = Cast::map($plugin);
            $route = Cast::string($plugin['route'] ?? '');
            unset($plugin['resource'], $plugin['configName']);
            if ($route !== '') {
                $plugin['routeUrl'] = (string)$this->uriBuilder->buildUriFromRoute($route, ['P' => [
                    'table' => IssueRepository::TABLE,
                    'uid' => $context->issue->uid ?? 0,
                    'fieldName' => 'intro',
                    'recordType' => '',
                    'pid' => $pid,
                    'richtextConfigurationName' => 'minimal',
                ]]);
            }
            $options[$name] = array_replace_recursive($plugin, Cast::map($options[$name] ?? []));
        }

        return ['json' => GeneralUtility::jsonEncodeForHtmlAttribute($options, false)];
    }
}
