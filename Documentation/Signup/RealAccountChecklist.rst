.. _signup-real-account-checklist:

=======================================
Checklist before the first real sign-up
=======================================

Brevo does not document four cases of its double opt-in. Try them once on your own account, with
an address of your own, before the sign-up goes live. The sign-up works whatever the answers are;
they tell you what your visitors will see.

On 20 December 2026 an existing contact was removed from a dedicated test list and signed
up again through the TYPO3 subscription service. Brevo sent a confirmation mail and left
the list empty until the link was opened. TYPO3 then verified the membership. Replaying
the TYPO3 redirect returned the already-subscribed page. The test did not reopen the
original Brevo link or change the contact's block status.

Before you start:

*  Set a double opt-in template in the master data, group "Sign-up".
*  Make a test list in Brevo and choose it as the default list.
*  Set the transport to "Brevo".

Then write down what happens:

#. **An existing contact signs up again.** Subscribe, confirm, remove the contact from the list in
   Brevo, subscribe again. Does a new mail arrive? Is the contact in the list after the click?
#. **A blocked contact signs up.** Block the contact in Brevo and subscribe. The extension sends
   nothing and shows "Please check your inbox". To see what Brevo would do, start the same double
   opt-in from a form in Brevo. If Brevo lifts the block by itself, tell the developers of this
   extension: the rule can then be loosened.
#. **The link is opened twice.** Open the link of the same mail a second time. The extension shows
   "This address is already subscribed". Does Brevo show an error page of its own before that?
#. **The link is opened after several weeks.** Keep one mail and open its link after three weeks, and
   again after five. Does it still subscribe? The setting :yaml:`newsletter.signup.requestLifetimeDays`
   (30 days) must be longer than the life of Brevo's link.

Two commands have to run, from cron or as scheduler tasks "Execute console commands":

*  :bash:`vendor/bin/typo3 newsletter:signup:retry` every minute
*  :bash:`vendor/bin/typo3 newsletter:signup:expire` once a day
