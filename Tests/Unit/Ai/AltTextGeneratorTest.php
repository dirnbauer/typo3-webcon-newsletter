<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit\Ai;

use Netresearch\NrLlm\Domain\Model\UsageStatistics;
use Netresearch\NrLlm\Domain\Model\VisionResponse;
use Netresearch\NrLlm\Domain\ValueObject\VisionContent;
use Netresearch\NrLlm\Service\LlmServiceManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconNewsletter\Ai\AltTextGenerator;

final class AltTextGeneratorTest extends TestCase
{
    #[Test]
    public function onlyTheCropAndTheLanguageGoToVision(): void
    {
        self::assertFalse((new AltTextGenerator())->available());
        $manager = $this->createMock(LlmServiceManagerInterface::class);
        $manager->expects(self::once())->method('vision')->with(self::callback(static function (array $parts): bool {
            self::assertCount(2, $parts);
            self::assertInstanceOf(VisionContent::class, $parts[0]);
            self::assertInstanceOf(VisionContent::class, $parts[1]);
            self::assertStringContainsString('de_DE', (string)$parts[0]->text);
            self::assertSame('data:image/jpeg;base64,' . base64_encode('crop'), $parts[1]->imageUrl);

            return true;
        }))->willReturn(new VisionResponse(" <b>Ein Boot</b>\n am See ", 'fixture', new UsageStatistics(2, 1, 3)));
        self::assertSame('Ein Boot am See', (new AltTextGenerator($manager))->describe('crop', 'de_DE'));
    }
}
