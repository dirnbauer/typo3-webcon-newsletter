<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Ai;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use Webconsulting\WebconNewsletter\Ai\ImageDrafts;
use Webconsulting\WebconNewsletter\Domain\Dto\SourceSelection;
use Webconsulting\WebconNewsletter\Domain\Enum\SourceMode;
use Webconsulting\WebconNewsletter\Domain\Exception\NewsletterException;
use Webconsulting\WebconNewsletter\Domain\Repository\ItemRepository;
use Webconsulting\WebconNewsletter\Email\EmailDocumentFactory;
use Webconsulting\WebconNewsletter\Tests\Functional\Source\SourceTestCase;

final class ImageDraftsTest extends SourceTestCase
{
    #[Test]
    public function aNewlyPublishedImageWinsEvenWithoutAnAiService(): void
    {
        $this->page(20);
        $issue = $this->createIssue();
        $items = $this->get(ItemRepository::class);
        $result = $this->collect($issue, new SourceSelection('pages', SourceMode::Fixed, [20]));
        $item = $items->saveCandidates($issue, $result->included, [], 1)[0];
        self::assertSame(0, $item->picture());
        foreach ([1 => ['hidden' => 1], 2 => ['fe_group' => '3'], 3 => []] as $uid => $fields) {
            $this->insert('tt_content', $uid, ['pid' => 20, 'CType' => 'textmedia', 'sorting' => $uid, 'assets' => 1, ...$fields]);
            $this->insert('sys_file', $uid, ['type' => 2, 'identifier' => '/' . $uid, 'name' => (string)$uid]);
            $this->insert('sys_file_reference', $uid, ['uid_local' => $uid, 'uid_foreign' => $uid, 'tablenames' => 'tt_content', 'fieldname' => 'assets']);
        }
        $drafts = $this->get(ImageDrafts::class);
        self::assertFalse($drafts->available($issue));
        $drafts->prepare($issue, $item);
        $mail = $this->get(EmailDocumentFactory::class)->forIssue($issue);
        self::assertSame(3, $mail->items[0]->imageFileUid);
        self::assertNull($mail->items[0]->aiImageAlt);
    }

    #[Test]
    public function onlyTheEditorWhoSawTheCurrentDraftCanUseIt(): void
    {
        $this->page(20);
        $issue = $this->createIssue();
        $items = $this->get(ItemRepository::class);
        $result = $this->collect($issue, new SourceSelection('pages', SourceMode::Fixed, [20]));
        $item = $items->saveCandidates($issue, $result->included, [], 1)[0];
        $drafts = $this->get(ImageDrafts::class);
        $cache = $this->get(CacheManager::class)->getCache('webcon_newsletter');
        $key = 'picture_1_' . $issue->uid . '_' . $item->uid;
        $cache->set($key, 'first');
        $preview = $drafts->preview($item);
        self::assertNotNull($preview);
        self::assertSame(0, $this->get(EmailDocumentFactory::class)->forIssue($issue)->items[0]->imageFileUid);
        $this->loginAs(2);
        self::assertNull($drafts->preview($item));
        $this->loginAs(1);
        $cache->set($key, 'replacement');
        try {
            $drafts->review($issue, $item, $preview['token'], 'Alt');
            self::fail('A replaced image must be reviewed again.');
        } catch (NewsletterException $error) {
            self::assertSame('webcon_newsletter.ai:error.imageGone', $error->label());
        }
        $drafts->review($issue, $item, hash('sha256', 'replacement'), null);
        self::assertNull($drafts->preview($item));
        self::assertSame($item->picture(), $items->find($item->uid)?->picture());
    }
}
