<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Configuration;

/** Fills {siteName} and the like in a standard text. Unknown placeholders stay as they are. */
final readonly class TextPlaceholders
{
    /**
     * @param array<string, string> $values name without braces => value
     */
    public static function fill(string $text, array $values): string
    {
        $replace = [];
        foreach ($values as $name => $value) {
            $replace['{' . $name . '}'] = $value;
        }

        return strtr($text, $replace);
    }
}
