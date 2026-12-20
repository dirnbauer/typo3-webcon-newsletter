<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Signup\Powermail;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\DataHandling\ItemsProcessorContext;
use TYPO3\CMS\Core\DataHandling\ItemsProcessorInterface;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Schema\Struct\SelectItem;
use TYPO3\CMS\Core\Schema\Struct\SelectItemCollection;
use TYPO3\CMS\Core\Site\Entity\Site;
use Webconsulting\WebconNewsletter\Contract\AccountDirectoryInterface;
use Webconsulting\WebconNewsletter\Support\Cast;

/** The lists of the Brevo account, for the select box in the Powermail plugin. */
#[Autoconfigure(public: true)]
readonly class ListItemsProvider implements ItemsProcessorInterface
{
    public function __construct(
        private AccountDirectoryInterface $accountDirectory,
    ) {}

    public function processItems(SelectItemCollection $items, ItemsProcessorContext $context): SelectItemCollection
    {
        $type = Cast::string($context->fieldConfiguration['type'] ?? 'select');
        $known = [];
        if ($context->site instanceof Site) {
            foreach ($this->accountDirectory->lists($context->site)->value ?? [] as $list) {
                $items->add(new SelectItem($type, sprintf('%s (%d)', $list->name, $list->id), (string)$list->id));
                $known[] = $list->id;
            }
        }
        // A chosen list stays chosen while Brevo does not answer, or after somebody deleted it there.
        $chosen = $context->row[$context->field] ?? 0;
        $chosen = Cast::int(is_array($chosen) ? ($chosen[0] ?? 0) : $chosen);
        if ($chosen > 0 && !in_array($chosen, $known, true)) {
            $language = $GLOBALS['LANG'] ?? null;
            $label = $language instanceof LanguageService ? $language->translate('plugin.list.unknown', 'webcon_newsletter.powermail', ['id' => $chosen]) : null;
            $items->add(new SelectItem($type, (string)($label ?? $chosen), (string)$chosen));
        }

        return $items;
    }
}
