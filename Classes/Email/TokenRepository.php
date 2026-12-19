<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Email;

/**
 * The colours, radius and fonts of the theme presets, as e-mail clients need them: hex values,
 * pixels and system font stacks. Read from the generated Resources/Private/Email/Tokens/tokens.php.
 *
 * @phpstan-type Scheme array<string, string>
 * @phpstan-type Preset array{light: Scheme, dark: Scheme, radius: int, font: string, fontHeading: string}
 */
class TokenRepository
{
    /** Desiderio's neutral preset. "custom" and unknown ids fall back to it. */
    public const string FALLBACK = 'b0';

    public const array TOKENS = ['background', 'foreground', 'card', 'card-foreground', 'primary', 'primary-foreground', 'muted', 'muted-foreground', 'border', 'link'];

    /** @var array<string, Preset>|null */
    private ?array $presets = null;

    /**
     * @return Preset
     */
    public function forPreset(string $preset): array
    {
        $presets = $this->all();

        return $presets[$preset] ?? $presets[self::FALLBACK];
    }

    public function has(string $preset): bool
    {
        return isset($this->all()[$preset]);
    }

    /**
     * @return list<string>
     */
    public function presets(): array
    {
        return array_map(strval(...), array_keys($this->all()));
    }

    /**
     * @return array<string, Preset>
     */
    private function all(): array
    {
        if ($this->presets === null) {
            /** @var array<string, Preset> $presets */
            $presets = require dirname(__DIR__, 2) . '/Resources/Private/Email/Tokens/tokens.php';
            $this->presets = $presets;
        }

        return $this->presets;
    }
}
