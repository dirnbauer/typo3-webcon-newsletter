<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit\Backend;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use Webconsulting\WebconNewsletter\Backend\Labels;
use Webconsulting\WebconNewsletter\Domain\Exception\NewsletterException;

final class LabelsTest extends TestCase
{
    private mixed $previousLang = null;

    protected function setUp(): void
    {
        $this->previousLang = $GLOBALS['LANG'] ?? null;
    }

    protected function tearDown(): void
    {
        $GLOBALS['LANG'] = $this->previousLang;
    }

    #[Test]
    public function exceptionTranslatesKnownLabelWithArguments(): void
    {
        $language = self::createStub(LanguageService::class);
        $language->method('sL')->willReturnMap([
            ['webcon_newsletter.domain:error.settingsFile', 'Cannot write {file}.'],
        ]);
        $language->method('getLocale')->willReturn(null);
        $GLOBALS['LANG'] = $language;

        $labels = new Labels(self::createStub(LanguageServiceFactory::class));
        $exception = new NewsletterException('Raw internal error', 1766180997, 'webcon_newsletter.domain:error.settingsFile', ['file' => 'settings.yaml']);

        self::assertSame('Cannot write settings.yaml.', $labels->exception($exception));
    }

    #[Test]
    public function exceptionUsesTranslatedGenericFallbackWhenTypo3ReturnsUnchangedReference(): void
    {
        // TYPO3 v14 LanguageService::sL() returns the unchanged label reference when a key is missing.
        $language = self::createStub(LanguageService::class);
        $language->method('sL')->willReturnMap([
            ['webcon_newsletter.domain:error.missing', 'webcon_newsletter.domain:error.missing'],
            ['webcon_newsletter.domain:error.unexpected', 'Ein unerwarteter Fehler ist aufgetreten.'],
        ]);
        $GLOBALS['LANG'] = $language;

        $labels = new Labels(self::createStub(LanguageServiceFactory::class));
        $exception = new NewsletterException('Raw internal SQLSTATE detail', 1766180999, 'webcon_newsletter.domain:error.missing');

        $message = $labels->exception($exception);

        self::assertSame('Ein unerwarteter Fehler ist aufgetreten.', $message);
        self::assertStringNotContainsString('SQLSTATE', $message);
        self::assertStringNotContainsString('error.missing', $message);
    }

    #[Test]
    public function exceptionFallsBackToStaticEnglishMessageWhenBothReferencesReturnUnchanged(): void
    {
        $language = self::createStub(LanguageService::class);
        $language->method('sL')->willReturnArgument(0);
        $GLOBALS['LANG'] = $language;

        $labels = new Labels(self::createStub(LanguageServiceFactory::class));
        $exception = new NewsletterException('Internal secret stack info', 1766180998, 'webcon_newsletter.domain:error.missing');

        $message = $labels->exception($exception);

        self::assertSame('An unexpected error occurred.', $message);
        self::assertStringNotContainsString('Internal secret', $message);
        self::assertStringNotContainsString('error.unexpected', $message);
    }
}
