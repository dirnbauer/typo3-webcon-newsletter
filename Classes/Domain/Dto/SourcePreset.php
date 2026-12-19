<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Domain\Dto;

/** A preset of plugin.tx_webconnewsletter.settings.presets. */
final readonly class SourcePreset
{
    public function __construct(
        public string $key,
        /** Text or label reference ("LLL:…"), as written in TypoScript. */
        public string $label,
        public SourceSelection $selection,
    ) {}
}
