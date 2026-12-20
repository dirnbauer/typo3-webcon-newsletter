<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Ai;

use Netresearch\NrLlm\Exception\BudgetExceededException;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Resource\DefaultUploadFolderResolver;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Webconsulting\WebconNewsletter\Backend\Access;
use Webconsulting\WebconNewsletter\Contract\CollectorInterface;
use Webconsulting\WebconNewsletter\Domain\Enum\LogAction;
use Webconsulting\WebconNewsletter\Domain\Exception\NewsletterException;
use Webconsulting\WebconNewsletter\Domain\Exception\NotEditableException;
use Webconsulting\WebconNewsletter\Domain\Model\Issue;
use Webconsulting\WebconNewsletter\Domain\Model\IssueItem;
use Webconsulting\WebconNewsletter\Domain\Repository\ItemRepository;
use Webconsulting\WebconNewsletter\Domain\Repository\LogRepository;
use Webconsulting\WebconNewsletter\Email\ImageResolver;

/** A draft belongs to one editor. Only the approved, labelled JPEG enters public storage. */
readonly class ImageDrafts
{
    public function __construct(
        private ImageGenerator $generator,
        private AltTextGenerator $descriptions,
        private ImageResolver $images,
        private SourceTextCollector $sourceText,
        private CollectorInterface $collector,
        private ItemRepository $items,
        private LogRepository $log,
        private Access $access,
        private DefaultUploadFolderResolver $folders,
        private LoggerInterface $logger,
        #[Autowire(service: 'cache.webcon_newsletter')]
        private FrontendInterface $cache,
    ) {}

    public function available(Issue $issue): bool
    {
        try {
            return function_exists('imagecreatefrompng') && function_exists('imagejpeg')
                && $this->generator->available() && $this->folder($issue) !== null;
        } catch (\Throwable) {
            return false;
        }
    }

    private function folder(Issue $issue): ?Folder
    {
        $user = $this->access->user();
        $folder = $user ? $this->folders->resolve($user, $issue->pid) : null;

        return $folder instanceof Folder && $folder->getStorage()->isPublic()
            && $folder->getStorage()->checkUserActionPermission('add', 'File')
            && $folder->checkActionPermission('write') ? $folder : null;
    }

    private function key(IssueItem $item): string
    {
        return 'picture_' . $this->access->userId() . '_' . $item->issue . '_' . $item->uid;
    }

    /** @return array{data: string, token: string, alt: string}|null */
    public function preview(IssueItem $item): ?array
    {
        $jpeg = $this->cache->get($this->key($item));

        return is_string($jpeg) ? ['data' => base64_encode($jpeg), 'token' => hash('sha256', $jpeg), 'alt' => $this->altPreview($item, $jpeg)['alt'] ?? ''] : null;
    }

    public function canDescribe(): bool
    {
        return $this->descriptions->available();
    }

    /** @return array{alt: string, token: string}|null */
    public function altPreview(IssueItem $item, string $bytes): ?array
    {
        $key = $this->key($item) . '_alt_' . hash('sha256', $bytes);
        $alt = $this->cache->get($key);

        return is_string($alt) ? ['alt' => $alt, 'token' => hash('sha256', $key . $alt)] : null;
    }

    private function suggestAlt(Issue $issue, IssueItem $item, string $bytes): void
    {
        try {
            $language = $this->sourceText->context($issue)->language->getLocale()->getName();
            $text = $this->descriptions->describe($bytes, $language);
            $this->cache->set($this->key($item) . '_alt_' . hash('sha256', $bytes), $text, [], 3600);
        } catch (\Throwable $error) {
            $this->logger->warning('No newsletter alt text for {item}: {type}', ['item' => $item->uid, 'type' => $error::class]);
            throw new NewsletterException('Alt text request failed.', 1797770101, $error instanceof BudgetExceededException
                ? 'webcon_newsletter.ai:error.budget' : 'webcon_newsletter.wizard:step5.alt.failed');
        }
    }

    /** Null token requests a draft. With a token, null alt discards it. */
    public function describe(Issue $issue, IssueItem $item, ?string $token, ?string $alt): void
    {
        $this->check($issue, $item);
        $candidate = $this->collector->recheck($issue, $item);
        if (!$candidate?->isIncluded() || (!$item->aiImageFileUid && $candidate->imageFileUid !== $item->imageFileUid)) {
            throw new NewsletterException('Not public.', 1797770102, 'webcon_newsletter.ai:error.notPublic');
        }
        $file = $item->showImage && $item->picture() && $item->aiImageAlt === '' ? $this->images->undescribed($item->picture()) : null;
        if ($file === null) {
            throw new NewsletterException('Image changed.', 1797770103, 'webcon_newsletter.ai:error.imageGone');
        }
        $bytes = $file['bytes'];
        if ($token === null) {
            $this->suggestAlt($issue, $item, $bytes);
            return;
        }
        if (($this->altPreview($item, $bytes)['token'] ?? null) !== $token) {
            throw new NewsletterException('Stale draft.', 1797770104, 'webcon_newsletter.ai:error.imageGone');
        }
        if ($alt !== null && trim($alt) !== '') {
            $this->items->update($issue, $item, ['ai_image_alt' => mb_substr(trim($alt), 0, 255)], $this->access->userId());
        }
        $this->cache->remove($this->key($item) . '_alt_' . hash('sha256', $bytes));
    }

    public function prepare(Issue $issue, IssueItem $item): void
    {
        $this->check($issue, $item);
        if ($item->picture() > 0) {
            return;
        }
        // The source may have gained an image since the issue was collected.
        $candidate = $this->collector->recheck($issue, $item);
        if ($candidate?->isIncluded() && $candidate->imageFileUid > 0) {
            $this->items->update($issue, $item, ['image_file' => $candidate->imageFileUid, 'show_image' => true], $this->access->userId());
            return;
        }
        if (!$this->available($issue)) {
            throw new NewsletterException('No image service.', 1766180230, 'webcon_newsletter.ai:error.noProvider');
        }
        $source = $this->sourceText->collect($item, $this->sourceText->context($issue));
        if (!$candidate?->isIncluded() || $source === null) {
            throw new NewsletterException('Not public.', 1766180231, 'webcon_newsletter.ai:error.notPublic');
        }
        try {
            $jpeg = NewsletterImage::jpeg($this->generator->generate($source, $this->access->userId()));
            $this->cache->set($this->key($item), $jpeg, [], 3600);
        } catch (\Throwable $error) {
            $this->logger->warning('No newsletter image for {item}: {type}', ['item' => $item->uid, 'type' => $error::class]);
            throw new NewsletterException('Image request failed.', 1766180232, $error instanceof BudgetExceededException
                ? 'webcon_newsletter.ai:error.budget' : 'webcon_newsletter.ai:error.image');
        }
        // Keep the image available for manual review even if vision is unavailable.
        if ($this->canDescribe()) {
            $this->suggestAlt($issue, $item, $jpeg);
        }
    }

    /** A null description discards the draft. An empty one uses the item title. */
    public function review(Issue $issue, IssueItem $item, string $token, ?string $alt): void
    {
        $this->check($issue, $item);
        $key = $this->key($item);
        $jpeg = $this->cache->get($key);
        if (!is_string($jpeg) || hash('sha256', $jpeg) !== $token || $item->picture() > 0) {
            throw new NewsletterException('Stale draft.', 1766180233, 'webcon_newsletter.ai:error.imageGone');
        }
        if ($alt !== null) {
            if (!$this->collector->recheck($issue, $item)?->isIncluded()) {
                throw new NewsletterException('Not public.', 1766180236, 'webcon_newsletter.ai:error.notPublic');
            }
            $fileUid = $this->publish($issue, $item, $jpeg);
            $user = $this->access->userId();
            $this->items->update($issue, $item, [
                'ai_image_file' => $fileUid,
                'ai_image_alt' => mb_substr(trim($alt), 0, 255),
                'show_image' => true,
            ], $user);
            $this->log->add($issue->uid, $issue->pid, LogAction::AiImageAccepted, $user, ['item' => $item->uid, 'file' => $fileUid]);
        }
        $this->cache->remove($key . '_alt_' . hash('sha256', $jpeg));
        $this->cache->remove($key);
    }

    private function publish(Issue $issue, IssueItem $item, string $jpeg): int
    {
        try {
            $folder = $this->folder($issue) ?? throw new \RuntimeException();
            $path = GeneralUtility::tempnam('newsletter-', '.jpg');
            try {
                if (file_put_contents($path, $jpeg) !== strlen($jpeg)) {
                    throw new \RuntimeException();
                }
                return $folder->addFile($path, 'newsletter-ai-' . $item->uid . '-' . bin2hex(random_bytes(6)) . '.jpg')->getUid();
            } finally {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        } catch (\Throwable $error) {
            $this->logger->warning('Newsletter image upload failed: {type}', ['type' => $error::class]);
            throw new NewsletterException('Upload failed.', 1766180234, 'webcon_newsletter.ai:error.imageSave');
        }
    }

    private function check(Issue $issue, IssueItem $item): void
    {
        if (!$issue->state->isEditable()) {
            throw NotEditableException::inState($issue->uid, $issue->state);
        }
        if ($item->issue !== $issue->uid || $item->excluded || $this->access->userId() <= 0) {
            throw new NewsletterException('Item unavailable.', 1766180235, 'webcon_newsletter.ai:error.gone');
        }
    }
}
