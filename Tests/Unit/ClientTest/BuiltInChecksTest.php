<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Unit\ClientTest;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconNewsletter\ClientTest\BuiltInChecks;
use Webconsulting\WebconNewsletter\Domain\Dto\PreflightResult;
use Webconsulting\WebconNewsletter\Domain\Enum\CheckState;
use Webconsulting\WebconNewsletter\Email\TokenRepository;
use Webconsulting\WebconNewsletter\Tests\Unit\Email\EmailFixture;

final class BuiltInChecksTest extends TestCase
{
    private const array FINE = ['foreground' => '#111111', 'background' => '#ffffff', 'card-foreground' => '#111111', 'card' => '#ffffff', 'muted-foreground' => '#555555', 'primary-foreground' => '#ffffff', 'primary' => '#1d4ed8', 'link' => '#1d4ed8'];

    #[Test]
    public function theFixtureIssuePassesEveryCheck(): void
    {
        $mail = EmailFixture::renderer()->render(EmailFixture::document());
        $tokens = new TokenRepository()->forPreset('b0');

        $results = BuiltInChecks::analyse($mail->html, $mail->text, $tokens['light'], $tokens['dark']);

        self::assertSame(['size', 'links', 'images', 'contrastLight', 'contrastDark', 'headings', 'language', 'text'], array_column($results, 'check'));
        foreach ($results as $result) {
            self::assertSame(CheckState::Passed, $result->state, $result->check . ': ' . implode(', ', $result->details));
            self::assertSame('webcon_newsletter.clienttests:check.' . $result->check . '.passed', $result->message);
        }
    }

    #[Test]
    public function aBrokenMailIsNamedCheckByCheck(): void
    {
        $html = '<html><body><h1>One</h1><h1>Two</h1><h3>Deep</h3>'
            . '<a href="/relative">Read on</a><a href="https://newsletter.example/empty"></a><a href="{{ unsubscribe }}">Unsubscribe</a>'
            . '<img src="http://newsletter.example/a.png" alt="A" width="10"><img src="https://newsletter.example/b.png" width="10">'
            . '<img src="https://newsletter.example/c.png" alt="" width="10"></body></html>';
        $pale = [...self::FINE, 'muted-foreground' => '#bbbbbb'];

        $results = self::byCheck(BuiltInChecks::analyse($html, "Text without the tag\n", self::FINE, $pale));

        self::assertSame(CheckState::Passed, $results['size']->state);
        self::assertSame(CheckState::Blocking, $results['links']->state);
        self::assertSame(['/relative (Read on)', 'https://newsletter.example/empty'], $results['links']->details);
        self::assertSame(2, $results['links']->arguments['count']);
        self::assertSame(CheckState::Blocking, $results['images']->state);
        self::assertSame(['http://newsletter.example/a.png', 'https://newsletter.example/b.png'], $results['images']->details);
        self::assertSame(CheckState::Passed, $results['contrastLight']->state);
        self::assertSame(CheckState::Blocking, $results['contrastDark']->state);
        self::assertSame(['muted-foreground / background: 1.9:1'], $results['contrastDark']->details);
        self::assertSame(CheckState::Warning, $results['headings']->state);
        self::assertSame(['h1 › h1 › h3'], $results['headings']->details);
        self::assertSame(CheckState::Blocking, $results['language']->state);
        self::assertSame(CheckState::Blocking, $results['text']->state);
    }

    #[Test]
    public function sizeWarnsBeforeGmailCutsTheMail(): void
    {
        $mail = static fn(int $bytes): string => '<html lang="en"><body><h1>x</h1>' . str_repeat('a', $bytes - 46) . '</body></html>';
        $state = static fn(int $bytes): CheckState => self::byCheck(BuiltInChecks::analyse($mail($bytes), '{{ unsubscribe }}', self::FINE, null))['size']->state;

        self::assertSame(CheckState::Passed, $state(BuiltInChecks::SIZE_WARNING - 1));
        self::assertSame(CheckState::Warning, $state(BuiltInChecks::SIZE_WARNING));
        self::assertSame(CheckState::Blocking, $state(BuiltInChecks::SIZE_BLOCKING));
    }

    #[Test]
    public function aLightOnlyMailHasNoDarkContrastAndAMissingTextPartHasItsOwnSentence(): void
    {
        $results = self::byCheck(BuiltInChecks::analyse('<html lang="de"><body><h1>x</h1></body></html>', ' ', self::FINE, null));

        self::assertArrayNotHasKey('contrastDark', $results);
        self::assertSame('de', $results['language']->arguments['language']);
        self::assertSame('webcon_newsletter.clienttests:check.textMissing.blocking', $results['textMissing']->message);
    }

    #[Test]
    public function contrastFollowsWcag(): void
    {
        self::assertEqualsWithDelta(21.0, BuiltInChecks::ratio('#000000', '#ffffff'), 0.001);
        self::assertEqualsWithDelta(21.0, BuiltInChecks::ratio('#fff', '000'), 0.001);
        self::assertEqualsWithDelta(4.54, BuiltInChecks::ratio('#767676', '#ffffff'), 0.01);
    }

    /**
     * @param list<PreflightResult> $results
     *
     * @return array<string, PreflightResult>
     */
    private static function byCheck(array $results): array
    {
        return array_column($results, null, 'check');
    }
}
