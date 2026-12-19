<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Configuration;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use Webconsulting\WebconNewsletter\Configuration\MasterData;
use Webconsulting\WebconNewsletter\Configuration\MasterDataFactory;
use Webconsulting\WebconNewsletter\Configuration\SettingsFile;
use Webconsulting\WebconNewsletter\Domain\Enum\ColorScheme;
use Webconsulting\WebconNewsletter\Domain\Enum\StatusPage;
use Webconsulting\WebconNewsletter\Domain\Enum\TrackingDecision;
use Webconsulting\WebconNewsletter\Domain\Enum\TransportName;
use Webconsulting\WebconNewsletter\Domain\Exception\NewsletterException;
use Webconsulting\WebconNewsletter\Legal\LawProfile;
use Webconsulting\WebconNewsletter\Tests\Functional\NewsletterTestCase;

final class SettingsTest extends NewsletterTestCase
{
    private const string FILE = <<<'YAML'
        # Comment at the top
        newsletter.storagePid: 2

        # Company, as in the commercial register
        newsletter.company.name: 'Example GmbH'
        newsletter.texts.en.topics: ['4: Product news', '5: Events']
        newsletter.brevo.defaultListIds: ['3']
        newsletter.legal.profiles: ['at']
        newsletter.legal.processingAgreementDate: '2027-01-31'
        newsletter.legal.trackingVerifiedDate: '2027-02-31'
        newsletter.signup.doiTemplateId.de: 8

        YAML;

    #[Test]
    public function masterDataAreReadWithTheirFallbacks(): void
    {
        $this->writeSettings(self::FILE . "desiderio.shadcn.preset: lagoon\ndesiderio.forms.brevo.doubleOptInTemplateId: '7'\n");

        $data = $this->masterData();

        self::assertSame(2, $data->storagePid);
        self::assertSame(TransportName::DryRun, $data->transport);
        self::assertSame('Example GmbH', $data->company->name);
        self::assertSame([3], $data->defaultListIds);
        self::assertSame([3], $data->signup->listIds, 'sign-ups fall back to the default lists');
        self::assertSame([3], $data->signup->femanagerListIds);
        self::assertSame(8, $data->signup->templateId('de'));
        self::assertSame(7, $data->signup->templateId('hu'), 'falls back to the template of Desiderio');
        self::assertSame(0, $data->signup->page(StatusPage::Pending));
        self::assertSame([LawProfile::Austria], $data->legal->profiles);
        self::assertSame('2027-01-31', $data->legal->processingAgreementDate?->format('Y-m-d'));
        self::assertNull($data->legal->trackingVerifiedDate, 'a day that does not exist is not a day');
        self::assertSame(TrackingDecision::Undecided, $data->legal->tracking);
        self::assertSame('lagoon', $data->design->preset);
        self::assertSame(ColorScheme::LightDark, $data->design->colorScheme);
        self::assertSame([4 => 'Product news', 5 => 'Events'], $data->textsFor('en-US')->topics);
        self::assertStringContainsString('{siteName}', $data->textsFor('de-AT')->reason);
        self::assertSame([1], $data->pageDoktypes);
        self::assertSame(40, $data->maxItems);
    }

    #[Test]
    public function theDefaultListsComeFromDesideriosFinisher(): void
    {
        $this->writeSettings("desiderio.forms.brevo.listIds: '11, 12'\n");

        self::assertSame([11, 12], $this->masterData()->defaultListIds);
    }

    #[Test]
    public function savingKeepsCommentsAndOtherKeysAndIsSeenAtOnce(): void
    {
        $this->writeSettings(self::FILE);

        $changed = $this->get(SettingsFile::class)->write($this->freshSite(), [
            'newsletter.storagePid' => 2,
            'newsletter.company.name' => 'Example AG',
            'newsletter.brevo.defaultListIds' => [],
            'newsletter.approval.fourEyes' => true,
        ]);

        self::assertSame(['newsletter.company.name', 'newsletter.brevo.defaultListIds', 'newsletter.approval.fourEyes'], $changed);
        $file = (string)file_get_contents($this->settingsFile());
        self::assertStringContainsString("# Comment at the top\n", $file);
        self::assertStringContainsString("# Company, as in the commercial register\nnewsletter.company.name: 'Example AG'\n", $file);
        self::assertStringNotContainsString('defaultListIds', $file, 'the default is not written down');
        $data = $this->get(MasterDataFactory::class)->forSite($this->get(SiteFinder::class)->getSiteByIdentifier('test'));
        self::assertSame('Example AG', $data->company->name);
        self::assertTrue($data->fourEyes);
    }

    #[Test]
    public function savingTheSameValuesDoesNotTouchTheFile(): void
    {
        $this->writeSettings(self::FILE);

        self::assertSame([], $this->get(SettingsFile::class)->write($this->freshSite(), ['newsletter.storagePid' => 2]));
        self::assertSame(self::FILE, file_get_contents($this->settingsFile()));
    }

    #[Test]
    public function aFileWithATreeIsWrittenByTheCore(): void
    {
        $this->writeSettings("newsletter:\n  storagePid: 2\nother.key: 1\n");

        $this->get(SettingsFile::class)->write($this->freshSite(), ['newsletter.company.name' => 'Example AG', 'newsletter.brevo.defaultListIds' => ['5']]);

        $data = $this->masterData();
        self::assertSame(2, $data->storagePid);
        self::assertSame('Example AG', $data->company->name);
        self::assertSame([5], $data->defaultListIds);
    }

    #[Test]
    public function aPlaceholderIsRefused(): void
    {
        $this->writeSettings(self::FILE);

        $this->expectException(NewsletterException::class);
        $this->expectExceptionCode(1766180114);
        $this->get(SettingsFile::class)->write($this->freshSite(), ['newsletter.design.footerNote' => 'Key: %env(BREVO_API_KEY)%']);
    }

    private function masterData(): MasterData
    {
        return $this->get(MasterDataFactory::class)->freshForSite($this->freshSite());
    }

    private function freshSite(): Site
    {
        return $this->get(SiteFinder::class)->getAllSites(false)['test'];
    }

    private function settingsFile(): string
    {
        return Environment::getConfigPath() . '/sites/test/settings.yaml';
    }

    private function writeSettings(string $content): void
    {
        file_put_contents($this->settingsFile(), $content);
    }
}
