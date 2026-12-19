<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use Webconsulting\WebconNewsletter\Contract\AccountDirectoryInterface;
use Webconsulting\WebconNewsletter\Contract\CollectorInterface;
use Webconsulting\WebconNewsletter\Contract\EmailRendererInterface;
use Webconsulting\WebconNewsletter\Contract\HandoverServiceInterface;
use Webconsulting\WebconNewsletter\Contract\PreflightRunnerInterface;
use Webconsulting\WebconNewsletter\Contract\SubscriptionServiceInterface;
use Webconsulting\WebconNewsletter\Contract\SummaryWriterInterface;
use Webconsulting\WebconNewsletter\Contract\TransportFactoryInterface;

final class InstallationTest extends NewsletterTestCase
{
    #[Test]
    public function theTablesAndTheColumnOfTheFrontendUserExist(): void
    {
        $schema = $this->getConnectionPool()->getConnectionForTable('tx_webconnewsletter_issue')->createSchemaManager();

        foreach (['issue', 'item', 'log', 'consent'] as $table) {
            self::assertTrue($schema->tablesExist(['tx_webconnewsletter_' . $table]), $table);
        }
        self::assertArrayHasKey('tx_webconnewsletter_subscribe', $schema->listTableColumns('fe_users'));
    }

    #[Test]
    public function theModulesAreRegisteredWithTheirLabels(): void
    {
        $provider = $this->get(ModuleProvider::class);
        $language = $this->get(LanguageServiceFactory::class)->create('en');
        foreach (['webcon_newsletter' => 'Newsletter', 'webcon_newsletter_issues' => 'Issues', 'webcon_newsletter_masterdata' => 'Master data', 'webcon_newsletter_clienttests' => 'Client tests'] as $identifier => $title) {
            $module = $provider->getModule($identifier);
            self::assertNotNull($module, $identifier);
            self::assertSame($title, $language->sL($module->getTitle()));
            self::assertNotSame('', $language->sL($module->getShortDescription()));
            self::assertSame('live', $module->getWorkspaceAccess());
        }
    }

    #[Test]
    public function everyContractHasAnImplementation(): void
    {
        foreach ([AccountDirectoryInterface::class, CollectorInterface::class, EmailRendererInterface::class, HandoverServiceInterface::class, PreflightRunnerInterface::class, SubscriptionServiceInterface::class, SummaryWriterInterface::class, TransportFactoryInterface::class] as $contract) {
            self::assertInstanceOf($contract, $this->get($contract));
        }
    }
}
