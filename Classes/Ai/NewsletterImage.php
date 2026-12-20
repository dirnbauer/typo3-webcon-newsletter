<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Ai;

use Webconsulting\WebconNewsletter\Email\ImageResolver;

/** Produce the final mail crop before applying the Commission's "Fully AI-Generated" PNG. */
final class NewsletterImage
{
    public static function jpeg(string $bytes): string
    {
        $size = @getimagesizefromstring($bytes);
        if (!$size || !in_array($size[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)
            || $size[0] < 550 || $size[1] < 275 || $size[0] * $size[1] > 8_500_000
        ) {
            throw new \UnexpectedValueException('Invalid image dimensions or format.');
        }
        $source = @imagecreatefromstring($bytes);
        $mark = imagecreatefrompng(__DIR__ . '/../../Resources/Private/Images/ai-generated.png');
        $height = ImageResolver::ITEM_WIDTH;
        $width = 2 * $height;
        $card = imagecreatetruecolor($width, $height);
        if (!$source || !$mark || !$card) {
            throw new \UnexpectedValueException('Cannot decode newsletter image.');
        }
        $cropHeight = min($size[1], intdiv($size[0], 2));
        $cropWidth = $cropHeight * 2;
        imagecopyresampled($card, $source, 0, 0, intdiv($size[0] - $cropWidth, 2), intdiv($size[1] - $cropHeight, 2),
            $width, $height, $cropWidth, $cropHeight);
        $w = imagesx($mark);
        $h = imagesy($mark);
        imagecopy($card, $mark, $width - $w - 20, $height - $h - 20, 0, 0, $w, $h);
        ob_start();
        try {
            imagejpeg($card, null, 86);

            return ob_get_contents() ?: throw new \RuntimeException('Cannot encode newsletter image.');
        } finally {
            ob_end_clean();
        }
    }
}
