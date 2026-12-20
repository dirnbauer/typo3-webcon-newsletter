.. _installation:

============
Installation
============

Requirements
============

*  PHP 8.4 or newer, TYPO3 14.3
*  a page tree with a site configuration

Optional:

=================================  ===============================================================
Package                            What it adds
=================================  ===============================================================
`webconsulting/desiderio`          the theme whose presets the mail wears, the seven status pages,
                                   and the sign-up with the Form Framework
`georgringer/news`                 news records as a content source
`in2code/powermail`                sign-up with Powermail forms
`in2code/femanager`                a checkbox in the registration and the profile of members
`netresearch/nr-vault`             keeps the API key encrypted
`netresearch/nr-llm`               AI drafts for summaries and missing images
`typo3/cms-scheduler`              runs the :ref:`commands <commands>`
=================================  ===============================================================

To offer picture drafts, enable PHP GD with PNG and JPEG support. Set up the OpenAI image
service in nr-llm (tested with 0.55.4) and give editors permission to add files to a public
default upload folder. Text and image providers are checked independently. On upgrade, apply
the database schema changes for ``ai_image_file`` and ``ai_image_alt`` on the item table.

Install
=======

.. rst-class:: bignums

#. Add the package and create the tables.

   .. code-block:: bash

      composer require webconsulting/webcon-newsletter
      vendor/bin/typo3 extension:setup
      vendor/bin/typo3 cache:flush

#. Add the site sets in :guilabel:`Sites > Setup`, or in
   :file:`config/sites/<site>/config.yaml`.

   .. code-block:: yaml

      dependencies:
        - webconsulting/webcon-newsletter

   =============================================  ====================================================
   Set                                            For
   =============================================  ====================================================
   `webconsulting/webcon-newsletter`              always
   `webconsulting/webcon-newsletter-powermail`    sign-up with Powermail, see :ref:`signup-powermail`
   `webconsulting/webcon-newsletter-femanager`    sign-up with femanager, see :ref:`signup-femanager`
   =============================================  ====================================================

#. Create a folder for the issues and enter it in :guilabel:`Sites > Settings`, or in
   :file:`config/sites/<site>/settings.yaml`. Page permissions of this folder decide who may edit
   issues. Without it, issues lie on the root page of the site.

   .. code-block:: yaml

      newsletter.storagePid: 12

#. Open :guilabel:`Content > Newsletter > Master data`. The box at the top lists what is missing.
   See :ref:`master-data`.

#. Set up the :ref:`commands <commands>` in cron or in the scheduler.

#. Give editors their :ref:`permissions <permissions>`.

Lock an installation to the dry run
===================================

A demo or a staging system must never send. Set this environment variable there:

.. code-block:: bash

   WEBCON_NEWSLETTER_FORCE_DRYRUN=1

With it Brevo cannot be reached, whatever the settings say. The modules show that it is set.
