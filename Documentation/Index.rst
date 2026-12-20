.. _start:

==============================
Newsletter for TYPO3 and Brevo
==============================

:Extension key:
    webcon_newsletter

:Package name:
    webconsulting/webcon-newsletter

:Version:
    |release| (not released yet)

:Language:
    en

:Author:
    webconsulting GmbH

:License:
    GPL-2.0-or-later

----

An editor puts a newsletter issue together from pages and news records of the site. TYPO3 renders it
in the theme of the site, checks it and hands it to Brevo as a campaign. Brevo sends it.

Visitors sign up with a form of the TYPO3 Form Framework, of Powermail or of femanager. All three use
the double opt-in of Brevo and one consent record in TYPO3.

.. important::

   Nothing here has been tested with a live Brevo account, and no issue has been looked at in real
   mail programs. The calls follow the published reference of Brevo, and the automated tests answer
   them from a list. Read :ref:`introduction-status` before you use the extension for real mail.

.. toctree::
   :maxdepth: 2
   :caption: Set up

   Introduction/Index
   Installation/Index
   Brevo/Index
   MasterData/Index
   Presets/Index
   Permissions/Index
   Commands/Index

.. toctree::
   :maxdepth: 2
   :caption: Use

   Editor/Index
   ClientTests/Index
   Signup/Index
   Law/Index
   Troubleshooting/Index

.. toctree::
   :maxdepth: 2
   :caption: Extend

   Developer/Index
   Languages/Index
