<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Components;

use TYPO3Fluid\Fluid\Core\Component\AbstractComponentCollection;
use TYPO3Fluid\Fluid\View\TemplatePaths;

/**
 * The e-mail components, used as <em:atom.button>. Siblings of Desiderio's atoms: same names, same
 * variants, same tokens, but tables and inline styles, because that is what mail clients render.
 *
 * The components read the theme from the variable "settings", which Fluid hands down to every
 * component by itself (Email\EmailRenderer::theme() builds it).
 */
final class EmailComponentCollection extends AbstractComponentCollection
{
    public function getTemplatePaths(): TemplatePaths
    {
        $templatePaths = new TemplatePaths();
        // No EXT: path: the mail is rendered by plain Fluid, in a test without TYPO3 too.
        $templatePaths->setTemplateRootPaths([dirname(__DIR__, 2) . '/Resources/Private/Email/Components/']);

        return $templatePaths;
    }
}
