<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Configuration;

use Webconsulting\WebconNewsletter\Domain\Enum\ColorScheme;

final readonly class DesignData
{
    /**
     * @param string $preset the preset for new issues: the newsletter's own, else the site's, never empty
     * @param string $logo FAL identifier ("1:/logo.png"), may be empty
     */
    public function __construct(
        public string $preset = self::DEFAULT_PRESET,
        public ColorScheme $colorScheme = ColorScheme::LightDark,
        public string $logo = '',
        public string $logoDark = '',
        public string $footerNote = '',
    ) {}

    /** Desiderio's neutral preset, for a site without Desiderio. */
    public const string DEFAULT_PRESET = 'b0';
}
