<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit\ClientTest;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconNewsletter\ClientTest\ProviderCatalogue;

final class ProviderCatalogueTest extends TestCase
{
    private const string FILE = __DIR__ . '/../../../Resources/Private/Data/ClientTestProviders.php';

    #[Test]
    public function aPriceWithoutTheDayItWasReadIsNotShown(): void
    {
        $entry = ['id' => 'a', 'name' => 'Example Tests', 'since' => '2010', 'price' => 'USD 10', 'plan' => 'Small', 'url' => 'https://tests.example/pricing'];

        $providers = ProviderCatalogue::read([
            [...$entry, 'readOn' => '2026-12-19'],
            $entry,
            [...$entry, 'readOn' => 'last week'],
            [...$entry, 'readOn' => '2026-02-30'],
        ]);

        self::assertSame(['USD 10', '', '', ''], array_column($providers, 'price'));
        self::assertSame(['Small', '', '', ''], array_column($providers, 'plan'));
        self::assertSame(['2026-12-19', '', '', ''], array_column($providers, 'readOn'));
    }

    #[Test]
    public function anEntryWithoutNameOrSecureAddressIsLeftOut(): void
    {
        self::assertSame([], ProviderCatalogue::read([
            ['name' => '', 'url' => 'https://tests.example/'],
            ['name' => 'Example Tests', 'url' => 'http://tests.example/'],
            'no entry',
        ]));
        self::assertSame([], ProviderCatalogue::read(null));
    }

    #[Test]
    public function theShippedFileNamesEveryPriceWithItsDay(): void
    {
        $raw = require self::FILE;
        $providers = ProviderCatalogue::read($raw);

        self::assertIsArray($raw);
        self::assertCount(count($raw), $providers, 'every shipped entry is complete');
        self::assertNotSame([], $providers);
        foreach ($providers as $provider) {
            self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $provider['readOn'], $provider['name']);
            self::assertMatchesRegularExpression('/^[a-z]+$/', $provider['id']);
        }
        self::assertCount(1, array_filter(array_column($providers, 'recommended')));
    }
}
