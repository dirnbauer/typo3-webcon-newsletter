<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Configuration;

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Configuration\Loader\YamlFileLoader;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteSettingsService;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Webconsulting\WebconNewsletter\Domain\Exception\NewsletterException;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * Writes "newsletter.*" into config/sites/<site>/settings.yaml and keeps everything else in the file:
 * comments, order and the other keys.
 *
 * TYPO3's own writer (SiteWriter::writeSettings()) dumps the whole file anew, and the comments are
 * gone. Where the file holds dotted keys ("newsletter.storagePid: 12"), this class changes only the
 * lines of the changed keys. A value equal to the set's default is removed, as the core's writer
 * does. Where the file holds the keys as a tree ("newsletter: { … }"), or where the changed file
 * would not read back as intended, the core's writer is used, and the comments are lost.
 *
 * @phpstan-type Value int|string|bool|list<string>
 */
readonly class SettingsFile
{
    public function __construct(
        private SiteSettingsService $siteSettingsService,
        private SiteConfigurationCache $siteConfigurationCache,
    ) {}

    public function path(Site $site): string
    {
        return Environment::getConfigPath() . '/sites/' . $site->getIdentifier() . '/settings.yaml';
    }

    /** False on an installation whose configuration is part of the deployment. */
    public function isWritable(Site $site): bool
    {
        $file = $this->path($site);

        return is_file($file) ? is_writable($file) : is_writable(dirname($file));
    }

    /**
     * Writes the changed settings. Keys are full ("newsletter.brevo.senderId"), values have the type
     * of the setting's definition.
     *
     * @param array<string, Value> $values
     *
     * @return list<string> the keys whose value changed
     *
     * @throws NewsletterException when the file cannot be written, or a value holds a placeholder
     */
    public function write(Site $site, array $values): array
    {
        $current = $this->siteSettingsService->getUncachedSettings($site);
        $defaults = $this->siteSettingsService->getSetSettings($site);
        $changes = [];
        foreach ($values as $identifier => $value) {
            if (!str_starts_with($identifier, MasterDataFactory::PREFIX)) {
                throw new \InvalidArgumentException('Not a setting of the newsletter: ' . $identifier, 1766180113);
            }
            if ($current->has($identifier) && $current->get($identifier) === $value) {
                continue;
            }
            $this->refusePlaceholder($identifier, $value);
            $changes[$identifier] = [
                'value' => $value,
                'default' => $defaults->has($identifier) && $defaults->get($identifier) === $value,
            ];
        }
        if ($changes === []) {
            return [];
        }
        $file = $this->path($site);
        if (!$this->isWritable($site)) {
            throw $this->notWritable($file);
        }
        $content = is_file($file) ? (string)file_get_contents($file) : '';
        $patched = self::patch($content, $changes);
        if ($patched === null) {
            $this->writeWithCore($site, $values);
        } elseif ($patched !== $content) {
            if (!GeneralUtility::writeFile($file, $patched, true)) {
                throw $this->notWritable($file);
            }
            $this->siteConfigurationCache->refresh();
        }

        return array_keys($changes);
    }

    /**
     * The file with the given keys changed, or null when the lines cannot be changed safely.
     *
     * @param array<string, array{value: Value, default: bool}> $changes
     */
    public static function patch(string $content, array $changes): ?string
    {
        try {
            $before = $content === '' ? [] : Yaml::parse($content);
        } catch (ParseException) {
            return null;
        }
        $before ??= [];
        // A tree has no line per key.
        if (!is_array($before) || array_key_exists(rtrim(MasterDataFactory::PREFIX, '.'), $before)) {
            return null;
        }
        // An imported file may set another value: then the default has to be written down.
        $mayRemove = !array_key_exists('imports', $before);

        $lines = $content === '' ? [] : explode("\n", rtrim($content, "\n"));
        foreach ($changes as $identifier => $change) {
            [$at, $length] = self::locate($lines, $identifier);
            if ($change['default'] && $mayRemove) {
                if ($at !== null) {
                    array_splice($lines, $at, $length);
                }
                continue;
            }
            $line = $identifier . ': ' . Yaml::dump($change['value'], 0);
            if ($at !== null) {
                array_splice($lines, $at, $length, [$line]);
                continue;
            }
            // A new key goes after the newsletter's last key, or at the end.
            $last = self::lastKey($lines);
            array_splice($lines, $last ?? count($lines), 0, [$line]);
        }
        $patched = $lines === [] ? '' : implode("\n", $lines) . "\n";

        // Read it back: the changed keys have their new values, everything else is untouched.
        try {
            $after = $patched === '' ? [] : Yaml::parse($patched);
        } catch (ParseException) {
            return null;
        }
        $before = Cast::map($before);
        $after = Cast::map($after ?? []);
        foreach ($changes as $identifier => $change) {
            $removed = $change['default'] && $mayRemove;
            if ($removed ? array_key_exists($identifier, $after) : ($after[$identifier] ?? null) !== $change['value']) {
                return null;
            }
            unset($before[$identifier], $after[$identifier]);
        }

        return $before === $after ? $patched : null;
    }

    /**
     * The line of a key and how many lines its value takes (block texts and block lists).
     *
     * @param list<string> $lines
     *
     * @return array{int|null, int}
     */
    private static function locate(array $lines, string $identifier): array
    {
        $pattern = '/^(["\']?)' . preg_quote($identifier, '/') . '\1\s*:(\s|$)/';
        foreach ($lines as $index => $line) {
            if (preg_match($pattern, $line) === 1) {
                return [$index, self::valueLength($lines, $index)];
            }
        }

        return [null, 0];
    }

    /**
     * @param list<string> $lines
     */
    private static function valueLength(array $lines, int $start): int
    {
        $length = 1;
        for ($index = $start + 1; $index < count($lines); $index++) {
            $line = $lines[$index];
            if (preg_match('/^(\s+\S|-(\s|$))/', $line) === 1) {
                $length = $index - $start + 1;
            } elseif (trim($line) !== '') {
                break;
            }
        }

        return $length;
    }

    /**
     * The index after the newsletter's last key and its value.
     *
     * @param list<string> $lines
     */
    private static function lastKey(array $lines): ?int
    {
        $last = null;
        foreach ($lines as $index => $line) {
            if (preg_match('/^(["\']?)' . preg_quote(MasterDataFactory::PREFIX, '/') . '/', $line) === 1) {
                $last = $index + self::valueLength($lines, $index);
            }
        }

        return $last;
    }

    /**
     * "%env(BREVO_API_KEY)%" in a footer note would print the key into every mail. The core refuses
     * new placeholders from its own settings form for the same reason.
     *
     * @param Value $value
     */
    private function refusePlaceholder(string $identifier, int|string|bool|array $value): void
    {
        foreach (is_array($value) ? $value : [$value] as $item) {
            if (is_string($item) && preg_match('/' . YamlFileLoader::PATTERN_PARTS . '/', $item) === 1) {
                throw new NewsletterException('A placeholder is not allowed in ' . $identifier, 1766180114, 'webcon_newsletter.domain:error.placeholder', ['setting' => $identifier]);
            }
        }
    }

    private function notWritable(string $file): NewsletterException
    {
        $relative = ltrim(substr($file, strlen(Environment::getProjectPath())), '/');

        return new NewsletterException('Unable to write ' . $relative, 1766180115, 'webcon_newsletter.domain:error.settingsFile', ['file' => $relative]);
    }

    /**
     * The core's way, as Site Management → Settings saves.
     *
     * @param array<string, Value> $values
     */
    private function writeWithCore(Site $site, array $values): void
    {
        // As the core's form does: only defined settings. The others stay in the file as they are.
        $defined = array_intersect_key(
            $this->siteSettingsService->getUncachedSettings($site)->getMap(),
            $this->siteSettingsService->getDefinitions($site),
        );
        $merged = [...$defined, ...$values];
        $newSettings = $this->siteSettingsService->createSettingsFromFormData($site, $merged);
        $this->siteSettingsService->writeSettings($site, $this->siteSettingsService->computeSettingsDiff($site, $newSettings)->asArray());
    }
}
