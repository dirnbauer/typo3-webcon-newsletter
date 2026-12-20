.. _commands:

============================
Commands and scheduler tasks
============================

Run these from cron, or in the scheduler with the task "Execute console commands".

=========================================  ===================  ==============================================
Command                                    How often            What it does
=========================================  ===================  ==============================================
`newsletter:signup:retry`                  every minute         Sends sign-ups and withdrawals again that Brevo
                                                                did not take, and checks new confirmations.
`newsletter:signup:expire`                 once a day           Removes the address from sign-ups nobody
                                                                confirmed within
                                                                :yaml:`newsletter.signup.requestLifetimeDays`.
`webcon-newsletter:sync-status`            every 15 minutes     Reads the state of scheduled issues and, once a
                                                                day for two weeks, the statistics of sent ones.
`webcon-newsletter:clean-dry-run`          when needed          Deletes old issues of the dry run.
=========================================  ===================  ==============================================

The modules never ask Brevo for a state when a page is opened, because Brevo allows few such requests
an hour. Without :bash:`webcon-newsletter:sync-status` an issue stays "Scheduled".

Clean up after the dry run
==========================

.. code-block:: bash

   vendor/bin/typo3 webcon-newsletter:clean-dry-run --days=30
   vendor/bin/typo3 webcon-newsletter:clean-dry-run --days=30 --execute

Without :bash:`--execute` the command only counts. :bash:`--site=<identifier>` limits it to one site.
Issues that Brevo has are never touched.

.. _commands-seed:

Create pages and a sample form
==============================

.. code-block:: bash

   vendor/bin/typo3 newsletter:pages:seed --site=<identifier>
   vendor/bin/typo3 newsletter:powermail:seed --site=<identifier>

:bash:`newsletter:pages:seed` creates the seven :ref:`status pages <signup-pages>` in every language of
the site and enters them in the master data. It needs Desiderio. Run it again at any time: pages that
exist keep their content.

==========================  ======================================================================
Option                      Meaning
==========================  ======================================================================
`--articles-page`           Page with the latest articles. Default: the home page
`--contact-page`            Page behind "Write to us". Default: the e-mail address or the imprint of
                            the master data
`--profile-page`            Page where members edit their profile
`--repair-properties`       Only sets the page properties again that keep the pages out of menus and
                            search engines
`--print-settings`          Prints the lines for :file:`settings.yaml` instead of writing them
`--allow-production`        Needed in the Production context
==========================  ======================================================================

:bash:`newsletter:powermail:seed` creates a page with a sample Powermail form. It also needs
:bash:`--allow-production` in the Production context.
