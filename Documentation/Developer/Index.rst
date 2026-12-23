.. _developer:

==========
Developers
==========

.. _developer-source:

A content source of your own
============================

A source turns a selection into candidates. Implement
:php:`Webconsulting\WebconNewsletter\Contract\ContentSourceInterface`. With autoconfiguration on, that registers it,
and the wizard needs no change. This one offers events from a table of your own:

.. code-block:: php
   :caption: EXT:my_extension/Classes/Newsletter/EventSource.php

   <?php

   declare(strict_types=1);

   namespace MyVendor\MyExtension\Newsletter;

   use TYPO3\CMS\Core\Site\Entity\Site;
   use Webconsulting\WebconNewsletter\Contract\ContentSourceInterface;
   use Webconsulting\WebconNewsletter\Domain\Dto\Candidate;
   use Webconsulting\WebconNewsletter\Domain\Dto\IssueContext;
   use Webconsulting\WebconNewsletter\Domain\Dto\SourceQuery;
   use Webconsulting\WebconNewsletter\Domain\Enum\LeftOutReason;
   use Webconsulting\WebconNewsletter\Domain\Enum\SourceMode;
   use Webconsulting\WebconNewsletter\Domain\Enum\TextSource;
   use Webconsulting\WebconNewsletter\Source\UrlBuilder;
   use Webconsulting\WebconNewsletter\Source\VisibilityGuard;

   final readonly class EventSource implements ContentSourceInterface
   {
       private const string TABLE = 'tx_myextension_event';
       private const int DETAIL_PAGE = 42;

       public function __construct(
           private VisibilityGuard $guard,
           private UrlBuilder $urlBuilder,
       ) {}

       public function getIdentifier(): string
       {
           return 'events';
       }

       public function getLabel(): string
       {
           return 'my_extension.messages:newsletter.events';
       }

       public function isAvailable(Site $site): bool
       {
           return true;
       }

       public function collect(SourceQuery $query): array
       {
           $field = $query->mode === SourceMode::Fixed ? 'uid' : 'pid';
           $candidates = [];
           foreach ($this->guard->rows(self::TABLE, $field, $query->uids) as $row) {
               if ((int)$row['deleted'] === 0 && (int)$row['sys_language_uid'] === 0) {
                   $candidates[] = $this->candidate($row, $query->context());
               }
           }

           return $candidates;
       }

       public function recheck(string $table, int $uid, IssueContext $context): ?Candidate
       {
           $row = $table === self::TABLE ? $this->guard->row($table, $uid) : null;

           return $row === null || (int)$row['deleted'] === 1 ? null : $this->candidate($row, $context);
       }

       private function candidate(array $row, IssueContext $context): Candidate
       {
           $uid = (int)$row['uid'];
           $translation = $this->guard->translation(self::TABLE, $row, $context->language->getLanguageId());
           $shown = $translation ?? $row;
           $candidate = new Candidate(
               source: $this->getIdentifier(),
               table: self::TABLE,
               uid: $uid,
               title: (string)$shown['title'],
               text: (string)$shown['teaser'],
               textSource: TextSource::Teaser,
               url: (string)$this->urlBuilder->page($context->site, $context->language, self::DETAIL_PAGE, [
                   'tx_myextension_event' => ['event' => $uid],
               ]),
           );
           $reason = $this->guard->recordReason($row, $context)
               ?? $this->guard->translationReason($translation, $context)
               ?? ($candidate->url === '' ? LeftOutReason::NoPublicUrl : null);

           return $reason === null ? $candidate : $candidate->leftOut($reason);
       }
   }

Rules a source has to keep:

*  `uid` is the uid of the record in the default language.
*  Return records that cannot be used as well, with a reason. The editor wants to know why one is missing.
*  Read live records only, and check access and translation. :php:`VisibilityGuard` does both.
*  :php:`recheck()` runs right before the hand-over. Return null for a record that is gone.

In the wizard, editors pick your records through a :ref:`prepared selection <presets>` with
:typoscript:`source = events`. The two pickers of step 2 are made for pages and news.

A check of your own
===================

Implement :php:`Webconsulting\WebconNewsletter\Contract\PreflightCheckInterface`. The result is passed, a warning or
blocking (:php:`PreflightResult` with a :php:`CheckState`). The shipped checks use the positions 10 to 900.

.. _developer-client-test:

A testing service of your own
=============================

Implement :php:`Webconsulting\WebconNewsletter\Contract\ClientTestServiceInterface`. The service can then be chosen in the
master data. Its key is stored like the key for Brevo, under `site:<site>:webcon_newsletter_clienttest`, or comes from the
environment variable :bash:`NEWSLETTER_CLIENTTEST_API_KEY`.

A form of another extension
===========================

Call :php:`Webconsulting\WebconNewsletter\Contract\SubscriptionServiceInterface::request()` with a
:php:`SubscriptionRequest`. It holds the site, the address, the text the person saw, the page and the language. The
result names the status page for the redirect. Never tell the visitor more than that, see :ref:`signup-privacy`.

To show the form in the list in the master data, implement
:php:`Webconsulting\WebconNewsletter\Backend\MasterData\SignupFormProviderInterface`.

Events
======

All are in the namespace :php:`Webconsulting\WebconNewsletter\Event`.

=======================================  =============================  ===============================================
Event                                    When                           What a listener can do
=======================================  =============================  ===============================================
:php:`AfterCandidatesCollectedEvent`     after all sources ran          add, remove or reorder candidates
:php:`BeforeIssueRenderedEvent`          before the mail is rendered    change the variables of the template
:php:`BeforeHandoverEvent`               after the checks, before the   stop the hand-over with :php:`veto()` and a
                                         call to Brevo                  reason the editor reads
:php:`AfterHandoverEvent`                after Brevo has the campaign   react, for example notify a channel
=======================================  =============================  ===============================================

Themes of the mail
==================

Mail programs know neither CSS variables nor modern colour functions. A script computes plain colours from the theme file
of Desiderio. Run it after the theme changed, and with :bash:`--check` in a pipeline:

.. code-block:: bash

   php Build/Scripts/generate-email-tokens.php [path/to/shadcn-theme.css]

.. _testing:

Tests
=====

.. code-block:: bash

   vendor/bin/phpunit -c packages/webcon_newsletter/Build/phpunit/UnitTests.xml
   vendor/bin/phpunit -c packages/webcon_newsletter/Build/phpunit/FunctionalTests.xml
   vendor/bin/phpstan analyse -c packages/webcon_newsletter/Build/phpstan.neon --memory-limit=2G

These commands use the project's dependencies. GitHub Actions also checks the extension on its
own with PHP 8.4 and 8.5. To reproduce those checks in a fresh checkout, run

.. code-block:: bash

   composer validate --strict
   composer install
   composer audit --abandoned=fail
   composer ci
   COMPOSER_PROCESS_TIMEOUT=900 composer ci:tests:functional

News 14.1.4 triggers four deprecations during TYPO3 14.3 startup. Standalone tests use
`the proposed News fix <https://github.com/georgringer/news/pull/2896>`__ as a development
dependency. The package repository in :file:`composer.json` pins the archive and metadata
to commit ``611e20d9`` so changes to the proposed fix cannot change the test environment.
When a release includes the fix, remove that repository, require the release in ``require-dev``
and rerun the functional suite. Projects installing Newsletter continue to choose their own
News version.

The standalone PHPStan configuration analyses the adapters that use femanager and Powermail
when their respective packages are installed. Run the project commands above in the TYPO3 lab
to check both licensed integrations and the Desiderio forms.

No test reaches the network: a fixture answers the requests to Brevo from a list and refuses every other call. Tests for
Desiderio, Powermail and femanager run only where the extension is installed.

*  Pictures of mails: :file:`Tests/Fixtures/Email/Snapshots`. After a wanted change run the unit tests with
   :bash:`UPDATE_SNAPSHOTS=1` and look at the result.
*  :file:`Tests/Browser/wizard.mjs` walks the wizard with the keyboard in a running backend, in the dry run, and scans each
   step for barriers. It needs Playwright and axe-core. The file says how to call it.
