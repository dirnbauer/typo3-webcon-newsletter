<?php

declare(strict_types=1);

/**
 * Renders the fixture issue into a folder, one file per preset, to look at it in a browser:
 *   php Tests/Fixtures/Email/render.php <folder> [items] [preset ...]
 * Run it where the lab's autoloader and PHP's intl are (in the lab: ddev exec).
 */

use Webconsulting\WebconNewsletter\Domain\Enum\ColorScheme;
use Webconsulting\WebconNewsletter\Email\TokenRepository;
use Webconsulting\WebconNewsletter\Tests\Unit\Email\EmailFixture;

require __DIR__ . '/../../../Build/phpunit/UnitTestsBootstrap.php';

$folder = rtrim($argv[1] ?? '', '/');
if ($folder === '' || !is_dir($folder)) {
    fwrite(STDERR, "Give an existing folder as the first argument.\n");
    exit(2);
}
$items = (int)($argv[2] ?? 8);
$presets = array_slice($argv, 3) ?: new TokenRepository()->presets();
$renderer = EmailFixture::renderer();
foreach ($presets as $preset) {
    $start = microtime(true);
    $mail = $renderer->render(EmailFixture::document($preset, $items));
    file_put_contents($folder . '/' . $preset . '.html', $mail->html);
    file_put_contents($folder . '/' . $preset . '.txt', $mail->text);
    printf("%-12s %6d bytes  %4d ms\n", $preset, $mail->bytes(), (microtime(true) - $start) * 1000);
}
$mail = $renderer->render(EmailFixture::document('b0', $items, ColorScheme::LightOnly, false));
file_put_contents($folder . '/b0-light-only-no-logo.html', $mail->html);
