<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit\Email;

use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Configuration\DesignData;
use Webconsulting\WebconNewsletter\Configuration\UtmData;
use Webconsulting\WebconNewsletter\Domain\Dto\EmailDocument;
use Webconsulting\WebconNewsletter\Domain\Dto\EmailItem;
use Webconsulting\WebconNewsletter\Domain\Dto\FooterData;
use Webconsulting\WebconNewsletter\Domain\Enum\ColorScheme;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Email\EmailImage;
use Webconsulting\WebconNewsletter\Email\EmailLabels;
use Webconsulting\WebconNewsletter\Email\EmailRenderer;
use Webconsulting\WebconNewsletter\Email\ImageResolver;
use Webconsulting\WebconNewsletter\Email\LinkDecorator;
use Webconsulting\WebconNewsletter\Email\PlainTextRenderer;
use Webconsulting\WebconNewsletter\Email\TokenRepository;

/**
 * A believable German issue of a fictional company, and a renderer that needs no TYPO3 instance:
 * labels come straight from email.xlf, images from a list. All names and addresses are invented.
 */
final class EmailFixture
{
    public const string BASE = 'https://newsletter.example/';

    public static function renderer(?EventDispatcherInterface $dispatcher = null): EmailRenderer
    {
        $labels = new class () extends EmailLabels {
            public function __construct() {}

            public function forLanguage(\TYPO3\CMS\Core\Site\Entity\SiteLanguage $language): array
            {
                return EmailFixture::labels($language->getLocale()->getLanguageCode());
            }
        };
        $images = new class () extends ImageResolver {
            public function __construct() {}

            public function item(int $fileUid, Site $site, string $fallbackAlt): ?EmailImage
            {
                return $fileUid > 0 ? new EmailImage(EmailFixture::BASE . 'fileadmin/_processed_/item-' . $fileUid . '.jpg', 550, 275, 'Foto: ' . $fallbackAlt) : null;
            }

            public function logo(string $identifier, Site $site, string $alt): ?EmailImage
            {
                return $identifier === '' ? null : new EmailImage(EmailFixture::BASE . 'fileadmin/_processed_/' . basename($identifier), 168, 36, $alt);
            }
        };
        $dispatcher ??= new class () implements EventDispatcherInterface {
            public function dispatch(object $event): object
            {
                return $event;
            }
        };

        return new EmailRenderer(new TokenRepository(), $images, $labels, new LinkDecorator(), new PlainTextRenderer(), $dispatcher);
    }

    /**
     * The English labels of email.xlf, and for the picture of a German issue the German words.
     *
     * @return array<string, string>
     */
    public static function labels(string $language = 'en'): array
    {
        $labels = [];
        $xml = simplexml_load_file(__DIR__ . '/../../../Resources/Private/Language/email.xlf');
        if ($xml === false) {
            throw new \RuntimeException('email.xlf cannot be read.', 1766190001);
        }
        foreach ($xml->file->unit as $unit) {
            $labels[str_replace('.', '_', (string)$unit['id'])] = (string)$unit->segment->source;
        }
        if ($language !== 'de') {
            return $labels;
        }

        return [...$labels, ...require __DIR__ . '/../../Fixtures/Email/labels.de.php'];
    }

    public static function site(): Site
    {
        return new Site('test', 1, [
            'base' => self::BASE,
            'websiteTitle' => 'Desiderio Lab',
            'languages' => [
                ['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/', 'flag' => 'us'],
                ['languageId' => 1, 'title' => 'Deutsch', 'locale' => 'de_AT.UTF-8', 'base' => '/de/', 'flag' => 'at'],
            ],
        ]);
    }

    /**
     * @param int $items how many of the twelve items
     */
    public static function document(string $preset = 'b0', int $items = 8, ColorScheme $scheme = ColorScheme::LightDark, bool $logo = true, string $preferencesFormId = ''): EmailDocument
    {
        $site = self::site();
        /** @var array{title: string, subject: string, preheader: string, intro: string, closing: string, items: list<array{title: string, text: string, path: string, source: string, image: int, date: string}>} $issue */
        $issue = require __DIR__ . '/../../Fixtures/Email/issue.de.php';
        $date = new \DateTimeImmutable('2027-01-14 12:00:00', new \DateTimeZone('Europe/Vienna'));

        return new EmailDocument(
            issue: Issue::fromRow(['uid' => 1, 'site_identifier' => 'test', 'title' => $issue['title'], 'issue_date' => '2027-01-14', 'sys_language_uid' => 1]),
            site: $site,
            language: $site->getLanguageById(1),
            title: $issue['title'],
            date: $date,
            subject: $issue['subject'],
            preheader: $issue['preheader'],
            introHtml: $issue['intro'],
            closing: $issue['closing'],
            items: array_map(static fn(array $item): EmailItem => new EmailItem(
                title: $item['title'],
                text: $item['text'],
                url: str_starts_with($item['path'], 'https://') ? $item['path'] : self::BASE . 'de/' . $item['path'],
                source: $item['source'],
                imageFileUid: $item['image'],
                date: $item['date'] === '' ? null : new \DateTimeImmutable($item['date'] . ' 12:00:00', new \DateTimeZone('Europe/Vienna')),
            ), array_slice($issue['items'], 0, $items)),
            footer: self::footer($preferencesFormId),
            preset: $preset,
            design: new DesignData($preset, $scheme, $logo ? '1:/newsletter/logo.png' : '', $logo ? '1:/newsletter/logo-dark.png' : ''),
            utm: new UtmData(true, 'newsletter', 'email', '2027-01-lab-brief-jaenner-2027'),
            siteName: 'Desiderio Lab',
        );
    }

    /**
     * @param list<EmailItem> $items
     */
    public static function withItems(EmailDocument $document, array $items, ?string $introHtml = null): EmailDocument
    {
        return new EmailDocument(
            $document->issue,
            $document->site,
            $document->language,
            $document->title,
            $document->date,
            $document->subject,
            $document->preheader,
            $introHtml ?? $document->introHtml,
            $document->closing,
            $items,
            $document->footer,
            $document->preset,
            $document->design,
            $document->utm,
            $document->siteName,
        );
    }

    public static function footer(string $preferencesFormId = ''): FooterData
    {
        return new FooterData(
            reason: 'Sie erhalten diese E-Mail, weil Sie den Newsletter von Desiderio Lab abonniert haben.',
            companyName: 'Northstar Advisory Group GmbH',
            address: ['Beispielgasse 12/3', '1010 Wien', 'Österreich'],
            registerCourt: 'Handelsgericht Wien',
            registerNumber: 'FN 000000 x',
            vatId: 'ATU00000000',
            representatives: 'Mara Beispiel, Jonas Muster',
            authority: 'Magistratisches Bezirksamt des I. Bezirkes',
            chamber: 'Wirtschaftskammer Wien',
            mediaOwner: 'Northstar Advisory Group GmbH',
            publisher: 'Northstar Advisory Group GmbH',
            publisherPlace: 'Wien',
            email: 'office@example.org',
            phone: '+43 1 000 00 00',
            imprintUrl: self::BASE . 'de/impressum',
            privacyUrl: self::BASE . 'de/datenschutz',
            disclosureUrl: '',
            disclosureInImprint: true,
            note: 'Northstar Advisory Group ist ein erfundenes Unternehmen. Alle Angaben in dieser Fußzeile sind Beispieldaten.',
            preferencesFormId: $preferencesFormId,
        );
    }
}
