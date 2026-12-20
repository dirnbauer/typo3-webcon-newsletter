.. _master-data:

===========
Master data
===========

:guilabel:`Content > Newsletter > Master data` holds what every issue of a site needs. Each site has
its own. The box at the top names what is missing and links to the field.

Where the values are stored
===========================

They are site settings in :file:`config/sites/<site>/settings.yaml`, so they can be part of a
deployment. The module changes only the lines of the settings you changed and keeps comments, as long
as the file uses keys with dots (:yaml:`newsletter.storagePid: 12`). In a file written as a tree the
comments are lost.

If the file cannot be written, the module says so. Change the settings in the repository then.

Groups
======

Brevo
   Transport, API key, lists an issue goes to, lists to leave out, addresses for test mails, and the
   testing service (see :ref:`client-tests`).

Sender
   The sender from Brevo and the address for replies. Somebody has to read the replies: requests to
   stop the newsletter arrive there too.

Company
   The footer of every mail. Which fields are required follows from the law profiles. See
   :ref:`law-footer`.

Sign-up
   Lists for new subscribers, templates for the confirmation mail, the consent text and the purpose in
   each language, topics, and the seven status pages. Optional: the number of Brevo's form for
   "Manage preferences" (:yaml:`newsletter.brevo.updateFormId`). Below it stand the forms that sign up
   for the newsletter, and the sign-ups that did not go through. See :ref:`signup`.

Legal
   Law profiles (Germany, Austria, Switzerland), the pages for imprint, privacy and disclosure, the
   date of the agreement with Brevo, and the decision on tracking.

Design
   Theme, light and dark or light only, logo for both, a note for the footer. Use PNG or JPEG for the
   logo: many mail programs show no SVG.

Standard texts
   Introduction, the reason why somebody receives the mail, and closing words, in each language. They
   may contain `{siteName}`, `{companyName}`, `{occasion}` and `{issueDate}`.

Settings outside the master data
================================

A few settings are for integrators and are not on this screen. Change them in
:guilabel:`Sites > Settings` or in the file:

==========================================  ======================================================
Setting                                     Meaning
==========================================  ======================================================
:yaml:`newsletter.storagePid`               Folder for issues and consent records
:yaml:`newsletter.approval.fourEyes`        Who edited an issue last cannot approve it
:yaml:`newsletter.sources.pageDoktypes`     Page types that may become items
:yaml:`newsletter.sources.newsDetailPid`    Page that shows a news record. Without it, news are
                                            left out
:yaml:`newsletter.sources.maxItems`         Most items of one issue
:yaml:`newsletter.utm.enabled`              Adds `utm` parameters to links to the own site
:yaml:`newsletter.utm.source`               Value of `utm_source`
:yaml:`newsletter.utm.medium`               Value of `utm_medium`
==========================================  ======================================================

Values taken from Desiderio
===========================

An empty field falls back to the setting of Desiderio, if the site has it:

==========================================  ======================================================
Empty setting                               Value used instead
==========================================  ======================================================
:yaml:`newsletter.design.preset`            :yaml:`desiderio.shadcn.preset`
:yaml:`newsletter.brevo.defaultListIds`     :yaml:`desiderio.forms.brevo.listIds`
:yaml:`newsletter.signup.doiTemplateId.*`   :yaml:`desiderio.forms.brevo.doubleOptInTemplateId`
==========================================  ======================================================

.. _master-data-settings:

All settings
============

.. typo3:site-set-settings:: PROJECT:/Configuration/Sets/WebconNewsletter/settings.definitions.yaml
   :name: webcon-newsletter
   :type:
   :Label:
   :default:
