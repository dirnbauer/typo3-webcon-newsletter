<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;

/** Every label the code names exists, and its ICU pattern can be formatted. */
final class LabelsTest extends NewsletterTestCase
{
    /** Classes that put a prefix before the key: file => prefix, pattern of the keys. */
    private const array PREFIXED = [
        'Handover/HandoverService.php' => ['webcon_newsletter.handover:', '/\'(refused\.\w+)\'/'],
        'Preflight/Check/*.php' => ['webcon_newsletter.preflight:', '/(?:passed|warned|blocked)\(\'([\w.]+)\'/'],
    ];

    #[Test]
    public function everyLabelExists(): void
    {
        $labels = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../Classes', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                // A reference that ends in a dot is completed at run time.
                preg_match_all('/\'(webcon_newsletter\.(?:domain|db|modules|sources|handover|preflight|ai|wizard|issues|powermail|femanager):[\w.]*\w)\'/', (string)file_get_contents($file->getPathname()), $found);
                array_push($labels, ...$found[1]);
            }
        }
        foreach (self::PREFIXED as $pattern => [$prefix, $keys]) {
            foreach (glob(__DIR__ . '/../../Classes/' . $pattern) ?: [] as $file) {
                preg_match_all($keys, (string)file_get_contents($file), $found);
                array_push($labels, ...array_map(static fn(string $key): string => $prefix . $key, $found[1]));
            }
        }
        $labels = array_values(array_unique($labels));
        self::assertGreaterThan(80, count($labels));

        $language = $this->get(LanguageServiceFactory::class)->create('en');
        self::assertSame([], array_values(array_filter($labels, static fn(string $label): bool => $language->sL($label) === '')));
        foreach ($labels as $label) {
            self::assertInstanceOf(\MessageFormatter::class, \MessageFormatter::create('en', $language->sL($label)), $label);
        }
    }
}
