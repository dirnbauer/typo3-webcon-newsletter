<?php

declare(strict_types=1);

namespace Webconsulting\WebconNewsletter\Tests\Functional\Signup;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Package\PackageManager;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use Webconsulting\WebconNewsletter\Backend\MasterData\FormFrameworkForms;
use Webconsulting\WebconNewsletter\Tests\Functional\NewsletterTestCase;

/** The list of forms in the master data, with Desiderio's newsletter elements. */
final class FormFrameworkFormsTest extends NewsletterTestCase
{
    protected array $coreExtensionsToLoad = ['extbase', 'fluid', 'frontend', 'workspaces', 'fluid_styled_content', 'form', 'felogin', 'rte_ckeditor'];

    protected array $testExtensionsToLoad = [
        'friendsoftypo3/content-blocks',
        'friendsoftypo3/visual-editor',
        'praetorius/vite-asset-collector',
        'webconsulting/visual-editor-enhancements',
        'webconsulting/desiderio',
        __DIR__ . '/../../..',
        __DIR__ . '/../Fixtures/Extensions/newsletter_fixtures',
    ];

    public static function setUpBeforeClass(): void
    {
        if (!is_dir(dirname(__DIR__, 4) . '/desiderio')) {
            self::markTestSkipped('Desiderio is not installed.');
        }
        parent::setUpBeforeClass();
    }

    #[Test]
    public function theListNamesPluginsAndDesideriosElementsOnce(): void
    {
        $this->insert(['pid' => 3, 'CType' => 'form_formframework', 'pi_flexform' => self::flexForm(FormFrameworkForms::DESIDERIO_FORM)]);
        $this->insert(['pid' => 4, 'CType' => 'desiderio_newslettersignup']);
        $this->insert(['pid' => 4, 'CType' => 'desiderio_newslettersignup', 'sys_language_uid' => 1, 'l18n_parent' => 2]);
        $this->insert(['pid' => 4, 'CType' => 'desiderio_newsletterinline']);
        $this->insert(['pid' => 1, 'CType' => 'desiderio_footermega', 'newsletter_label' => 'Stay informed']);
        // None of these prints a form that a visitor can send.
        $this->insert(['pid' => 1, 'CType' => 'desiderio_footermega', 'newsletter_label' => '']);
        $this->insert(['pid' => 4, 'CType' => 'desiderio_waitlistsignup', 'hidden' => 1]);
        $this->insert(['pid' => 4, 'CType' => 'desiderio_waitlistsignup', 'deleted' => 1]);
        $this->insert(['pid' => 4, 'CType' => 'desiderio_waitlistsignup', 't3ver_wsid' => 1]);
        $this->insert(['pid' => 4, 'CType' => 'form_formframework', 'pi_flexform' => self::flexForm('EXT:desiderio/Resources/Private/Forms/DesiderioContact.form.yaml')]);

        $forms = $this->get(FormFrameworkForms::class)->forms($this->site());

        self::assertSame(['1', '3', '4'], array_column($forms, 'where'));
        self::assertSame(['Desiderio newsletter'], array_values(array_unique(array_column($forms, 'title'))));
    }

    /** A new element of Desiderio with the newsletter form belongs into the constant. */
    #[Test]
    public function everyElementOfDesiderioWithTheFormIsKnown(): void
    {
        self::assertTrue($this->get(PackageManager::class)->isPackageActive('desiderio'));
        $types = [];
        foreach (glob(ExtensionManagementUtility::extPath('desiderio') . 'ContentBlocks/ContentElements/*/templates/frontend.html') ?: [] as $template) {
            if (str_contains((string)file_get_contents($template), FormFrameworkForms::DESIDERIO_FORM)) {
                preg_match('/^typeName: (\S+)$/m', (string)file_get_contents(dirname($template, 2) . '/config.yaml'), $type);
                $types[] = $type[1] ?? $template;
            }
        }
        sort($types);

        self::assertSame(FormFrameworkForms::DESIDERIO_ELEMENTS, $types);
    }

    /**
     * @param array<string, int|string> $row
     */
    private function insert(array $row): void
    {
        $this->getConnectionPool()->getConnectionForTable('tt_content')->insert('tt_content', $row);
    }

    private static function flexForm(string $identifier): string
    {
        return '<T3FlexForms><data><sheet index="sDEF"><language index="lDEF"><field index="settings.persistenceIdentifier"><value index="vDEF">' . $identifier . '</value></field></language></sheet></data></T3FlexForms>';
    }
}
