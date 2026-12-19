<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\ClientTest;

use TYPO3\CMS\Core\Utility\GeneralUtility;
use Webconsulting\WebconNewsletter\Support\Cast;

/**
 * The testing services the module names, from Resources/Private/Data/ClientTestProviders.php.
 *
 * @phpstan-type Provider array{id: string, name: string, since: string, price: string, plan: string, readOn: string, url: string, recommended: bool}
 */
readonly class ProviderCatalogue
{
    public const string FILE = 'EXT:webcon_newsletter/Resources/Private/Data/ClientTestProviders.php';

    /**
     * @return list<Provider>
     */
    public function all(): array
    {
        $file = GeneralUtility::getFileAbsFileName(self::FILE);

        return self::read($file !== '' && is_file($file) ? require $file : []);
    }

    /**
     * A price without the day it was read is not a fact: it is dropped. An entry without a name or a
     * secure address is left out.
     *
     * @return list<Provider>
     */
    public static function read(mixed $data): array
    {
        $providers = [];
        foreach (Cast::listOfMaps($data) as $entry) {
            $readOn = Cast::string($entry['readOn'] ?? '');
            $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $readOn);
            $dated = $day !== false && $day->format('Y-m-d') === $readOn;
            $url = Cast::string($entry['url'] ?? '');
            $name = trim(Cast::string($entry['name'] ?? ''));
            if ($name === '' || !str_starts_with($url, 'https://')) {
                continue;
            }
            $providers[] = [
                'id' => Cast::string($entry['id'] ?? ''),
                'name' => $name,
                'since' => Cast::string($entry['since'] ?? ''),
                'price' => $dated ? trim(Cast::string($entry['price'] ?? '')) : '',
                'plan' => $dated ? trim(Cast::string($entry['plan'] ?? '')) : '',
                'readOn' => $dated ? $readOn : '',
                'url' => $url,
                'recommended' => Cast::bool($entry['recommended'] ?? false),
            ];
        }

        return $providers;
    }
}
