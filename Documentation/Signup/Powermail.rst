.. _signup-powermail:

=========
Powermail
=========

Add the set `webconsulting/webcon-newsletter-powermail` to the site. The Powermail plugin then has five more
fields at the end of its first tab. They appear after a new plugin was saved once.

========================================  =========================================================================
Field                                     Meaning
========================================  =========================================================================
Sign up for the newsletter through Brevo  Switches the sign-up on for this form.
Newsletter list                           A list from Brevo, or the default list of the site.
Marker of the e-mail field                Default: `email`
Marker of the consent checkbox            Default: `newsletter`. The sign-up happens only when the box is ticked. Its
                                          label is stored as the text of the consent. Empty: sending the form is the
                                          sign-up.
This form only collects sign-ups          Powermail stores no copy and sends no mails.
========================================  =========================================================================

.. important::

   Leave Powermail's own double opt-in off. With both switched on, a person would have to confirm two mails. The
   extension then makes no sign-up at all, writes this to the log, and the master data show the form as "Configured
   twice".

A sample form
=============

.. code-block:: bash

   vendor/bin/typo3 newsletter:powermail:seed --site=<identifier>

It creates a page with a form that has an e-mail field and a checkbox for the consent, in every language of the
site.
