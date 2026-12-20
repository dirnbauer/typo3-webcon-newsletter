<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Email;

use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\FileProcessingAspect;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Resource\ProcessedFile;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Source\UrlBuilder;

/**
 * Turns a file into an image a mail client shows: JPEG or PNG (Outlook knows neither WebP, AVIF nor
 * SVG), twice the size it is drawn at and no more, behind an absolute https URL. A file that cannot
 * be used gives null and the mail goes without the image: a missing picture never stops an issue.
 */
class ImageResolver
{
    /** The width of a card inside its border, in the 600 px layout. */
    public const int ITEM_WIDTH = 550;
    public const int LOGO_HEIGHT = 40;
    public const int LOGO_MAX_WIDTH = 220;

    public function __construct(
        private readonly ResourceFactory $resourceFactory,
        private readonly Context $context,
    ) {}

    private const array CROP = ['width' => self::ITEM_WIDTH * 2 . 'c', 'height' => self::ITEM_WIDTH . 'c'];

    /**
     * Only public images without an existing description are eligible.
     * @return array{url: string, bytes: string}|null
     */
    public function undescribed(int $fileUid): ?array
    {
        try {
            $file = $this->resourceFactory->getFileObject($fileUid);
            if (!$file->getStorage()->isPublic() || !$file->exists() || !$file->isImage() || trim((string)$file->getProperty('alternative')) !== '') {
                return null;
            }

            $crop = $this->crop($file, self::CROP);
            $url = (string)$crop->getPublicUrl();
            $bytes = $crop->getContents();

            return $url !== '' && $bytes !== '' ? ['url' => $url, 'bytes' => $bytes] : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** The picture of an item, cut to two by one so that all cards look alike. */
    public function item(int $fileUid, Site $site, string $fallbackAlt): ?EmailImage
    {
        if ($fileUid <= 0) {
            return null;
        }
        try {
            $file = $this->resourceFactory->getFileObject($fileUid);

            return $this->process($file, self::CROP, $site, $fallbackAlt, self::ITEM_WIDTH);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param string $identifier combined identifier of the master data: "1:/logo.png"
     */
    public function logo(string $identifier, Site $site, string $alt): ?EmailImage
    {
        if (trim($identifier) === '') {
            return null;
        }
        try {
            $file = $this->resourceFactory->retrieveFileOrFolderObject($identifier);
            if (!$file instanceof FileInterface) {
                return null;
            }
            $image = $this->process($file, ['maxWidth' => self::LOGO_MAX_WIDTH * 2, 'maxHeight' => self::LOGO_HEIGHT * 2], $site, $alt, self::LOGO_MAX_WIDTH);

            // The alt text of a logo is the name it stands for, whatever the file's metadata say.
            return $image === null ? null : new EmailImage($image->url, $image->width, $image->height, $alt, $image->file);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param array<string, int|string> $instructions
     */
    private function process(FileInterface $file, array $instructions, Site $site, string $fallbackAlt, int $maxDrawnWidth): ?EmailImage
    {
        if (!$file instanceof \TYPO3\CMS\Core\Resource\File && !$file instanceof \TYPO3\CMS\Core\Resource\FileReference) {
            return null;
        }
        $original = $file instanceof \TYPO3\CMS\Core\Resource\FileReference ? $file->getOriginalFile() : $file;
        if (!$original->exists() || !$original->isImage()) {
            return null;
        }
        $processed = $this->crop($original, $instructions);
        $width = (int)$processed->getProperty('width');
        $height = (int)$processed->getProperty('height');
        $url = $this->absolute((string)$processed->getPublicUrl(), $site);
        if ($url === '' || $width <= 0 || $height <= 0 || !in_array(strtolower($processed->getExtension()), ['jpg', 'jpeg', 'png'], true)) {
            return null;
        }
        // Drawn at half its pixels where it is large enough, so it stays sharp on dense screens.
        $drawnWidth = min($maxDrawnWidth, max(1, intdiv($width, 2)));
        if ($width < $maxDrawnWidth) {
            $drawnWidth = $width;
        }
        $alt = trim((string)$original->getProperty('alternative'));

        return new EmailImage($url, $drawnWidth, (int)max(1, round($height * $drawnWidth / $width)), $alt !== '' ? $alt : $fallbackAlt, $original->getStorage()->isPublic() ? $processed : null);
    }

    /** @param array<string, int|string> $instructions */
    private function crop(File $original, array $instructions): ProcessedFile
    {
        // PNG stays PNG (a logo with transparency), everything else becomes JPEG.
        $instructions['fileExtension'] = strtolower($original->getExtension()) === 'png' || strtolower($original->getExtension()) === 'svg' ? 'png' : 'jpg';
        // A deferred backend URL needs a logged-in editor. Produce the public crop
        // now, even on the first preview, without changing later backend thumbnails.
        $previous = $this->context->hasAspect('fileProcessing') ? $this->context->getAspect('fileProcessing') : null;
        $this->context->setAspect('fileProcessing', new FileProcessingAspect(false));
        try {
            return $original->process(ProcessedFile::CONTEXT_IMAGECROPSCALEMASK, $instructions);
        } finally {
            if ($previous === null) {
                $this->context->unsetAspect('fileProcessing');
            } else {
                $this->context->setAspect('fileProcessing', $previous);
            }
        }
    }

    private function absolute(string $url, Site $site): string
    {
        if ($url === '') {
            return '';
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $url) !== 1) {
            $base = $site->getBase();
            $url = $base->getScheme() . '://' . $base->getAuthority() . '/' . ltrim($url, '/');
        }

        return UrlBuilder::isPublic($url) ? $url : '';
    }
}
