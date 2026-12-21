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

   A live Brevo test covered double opt-in and all seven wizard steps on a one-address test list.
   Read :ref:`introduction-status` for the scope of the test and the checks still needed
   before you send to subscribers.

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
