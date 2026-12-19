<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider;

return array_map(
    static fn(string $file): array => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:webcon_newsletter/Resources/Public/Icons/' . $file,
    ],
    [
        'webcon-newsletter-module' => 'module-newsletter.svg',
        'webcon-newsletter-issue' => 'issue.svg',
        'webcon-newsletter-masterdata' => 'masterdata.svg',
        'webcon-newsletter-clienttests' => 'clienttests.svg',
    ],
);
