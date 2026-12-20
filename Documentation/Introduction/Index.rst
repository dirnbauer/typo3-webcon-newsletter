.. _introduction:

============
Introduction
============

What it does
============

*  Collects pages and news for an issue: single records, everything below a page, whole news folders,
   or a selection that an integrator prepared in TypoScript.
*  Renders the issue as HTML and as plain text, with one of fifteen colour themes of
   `Desiderio <https://github.com/dirnbauer/desiderio>`__ in light and dark.
*  Runs 24 checks before an issue is approved, and again before it is handed over.
*  Creates the campaign in Brevo, schedules it and reads its state and statistics back.
*  Takes sign-ups from three kinds of forms and keeps a record of each consent.
*  Shows all screens in English, German, Chinese and Hungarian.

What it does not do
===================

*  It does not send newsletters itself. Brevo does.
*  It holds no list of subscribers. Contacts and unsubscribes live in Brevo.
*  It offers no free layout editor. The mail has one structure, so it stays accessible and readable.
*  It does not support the exceptions for existing customers that some countries allow.
*  It gives no legal advice.

The dry run
===========

Without an API key, and as long as nobody changes the setting :yaml:`newsletter.transport`, the
extension works in the dry run. Lists, senders and the account are fictional, every step can be
walked to the end, and no request leaves the server. The screens say "Dry run" wherever a fact of
Brevo would stand.

.. _introduction-status:

What has been tested, and what has not
======================================

Tested by automated tests, without a network:

*  collecting, rendering, the checks, the states of an issue, the approval and the hand-over in the
   dry run
*  the requests to Brevo and the handling of its answers, against answers written after the
   published reference
*  the sign-up with all three kinds of forms, in English and German

On 20 December 2026 the renderer and Brevo transport were tested directly on a live account.
The test created a separate list and a draft, attached the list, scheduled the campaign and
read back its status. Brevo reported one message sent, one delivered and no bounces.
Separate drafts were used to check creation, updates and recovery without campaign tags.

The same address completed double opt-in. The test followed the link from the inbox and
passed the signed redirect to the TYPO3 confirmation endpoint. TYPO3 verified membership
with Brevo. A second request to the endpoint returned the already-subscribed page.

The test ran all seven steps through the backend controller in an isolated database. The
wizard created a Brevo draft and its test mail reached the inbox. With the processing
agreement date missing, approval was blocked. A separate offline run used simulated Brevo
responses for hand-over, scheduling, cancellation, rescheduling and status synchronisation.

Still to check:

*  **Live approval through delivery.** Follow :ref:`brevo-first-issue` with verified account settings.
*  **Sign-up forms and edge cases.** Test your forms and follow :ref:`signup-real-account-checklist`.
*  **Appearance in mail programs.** Use the :ref:`client tests <client-tests>` to check the layout.

Thanks
======

The AI drafts run on nr-llm, and the API key lies in nr-vault. Thank you to Sebastian Mendel (Lufox)
for both.
