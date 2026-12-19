<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit\Ai;

use Netresearch\NrLlm\Service\Feature\CompletionServiceInterface;
use Netresearch\NrLlm\Service\LlmServiceManagerInterface;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconNewsletter\Ai\Availability;
use Webconsulting\WebconNewsletter\Ai\PromptFactory;
use Webconsulting\WebconNewsletter\Ai\SourceTextCollector;
use Webconsulting\WebconNewsletter\Ai\SummaryWriter;

final class AvailabilityTest extends TestCase
{
    #[Test]
    public function aProviderThatCanAnswerIsNeeded(): void
    {
        $completion = self::createStub(CompletionServiceInterface::class);
        $ready = self::createStub(LlmServiceManagerInterface::class);
        $ready->method('hasAvailableProvider')->willReturn(true);
        $empty = self::createStub(LlmServiceManagerInterface::class);
        $empty->method('hasAvailableProvider')->willReturn(false);
        $broken = self::createStub(LlmServiceManagerInterface::class);
        $broken->method('hasAvailableProvider')->willThrowException(new \RuntimeException('broken', 1766180231));

        self::assertSame($completion, (new Availability($ready, $completion))->completion());
        self::assertTrue((new Availability($ready, $completion))->isAvailable());
        self::assertFalse((new Availability($ready))->isAvailable());
        self::assertFalse((new Availability($empty, $completion))->isAvailable());
        self::assertFalse((new Availability($broken, $completion))->isAvailable());
    }

    /** The autoloader is told not to know EXT:nr_llm, as in an installation without it. */
    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function theClassesLoadWithoutTheExtension(): void
    {
        foreach (spl_autoload_functions() as $loader) {
            spl_autoload_unregister($loader);
            spl_autoload_register(static function (string $class) use ($loader): void {
                if (!str_starts_with($class, 'Netresearch\\')) {
                    $loader($class);
                }
            });
        }

        self::assertFalse(interface_exists(LlmServiceManagerInterface::class));
        self::assertFalse(interface_exists(CompletionServiceInterface::class));
        foreach ([SummaryWriter::class, SourceTextCollector::class, PromptFactory::class, Availability::class] as $class) {
            self::assertTrue(class_exists($class));
        }
        self::assertFalse((new Availability())->isAvailable());
        self::assertNull((new Availability())->completion());
    }
}
