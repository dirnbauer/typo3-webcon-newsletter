.. _troubleshooting:

===============
Troubleshooting
===============

The modules say what is wrong and where to fix it. This page is for the cases where that is not enough.

Error codes of the sign-up
==========================

The code stands in the list "Sign-ups that did not go through" in the master data, in the consent record
and in the log. Visitors never see it.

===========  ===================================================  ========================================
Code         Cause                                                What to do
===========  ===================================================  ========================================
`NL-1001`    The address is missing or malformed.                 Nothing. The visitor sees it at the field.
`NL-1002`    Brevo does not accept the address.                   Nothing. The visitor sees it at the field.
`NL-2001`    The consent box was not ticked.                      Nothing. The visitor sees it at the field.
`NL-3001`    Brevo could not be reached.                          Wait. It is sent again by itself.
`NL-3002`    Brevo did not answer within three seconds.           Wait. It is sent again by itself.
`NL-3003`    Brevo takes no more requests for the moment.         Wait. It is sent again by itself.
`NL-3004`    Brevo had an error of its own.                       Wait. It is sent again by itself.
`NL-3005`    Too many attempts from one client or for one         Nothing. Nothing was sent.
             address.
`NL-4001`    The address is blocked in Brevo.                     Only if the person writes to you: lift the
                                                                  block in Brevo. Then they can sign up
                                                                  again.
`NL-4002`    The address left this list before.                   As above: lift the unsubscribe in Brevo.
`NL-5001`    The API key is missing or refused.                   Enter a valid key in the master data.
`NL-5002`    No confirmation template for this language, or       Set the template in the group "Sign-up".
             Brevo does not know it.
`NL-5003`    The list is missing or was deleted in Brevo.         Choose a list in the group "Sign-up".
`NL-5004`    The account or its sender is not ready, or the key   Check account and sender in Brevo.
             may not do this.
`NL-5005`    The plan lacks the function, or the credits are      Check the plan in Brevo.
             used up.
`NL-5006`    Brevo refused for another reason.                    The log holds the reason Brevo gave.
===========  ===================================================  ========================================

Temporary errors (`NL-3001` to `NL-3004`) are repeated after 1, 5 and 30 minutes, then after 2 and 12
hours. That needs the command :bash:`newsletter:signup:retry`. After the last attempt, and after errors in
the configuration, press :guilabel:`Send again` once the cause is fixed.

If the module `Reports` is installed, the status report shows for each site whether the sign-up works, when
Brevo last accepted a request, and how many are waiting or failed.

Questions
=========

No module "Newsletter" appears.
   The user lacks the modules, or works in a workspace. See :ref:`permissions`.

"No site uses the newsletter yet".
   Add the site set to the site, and flush the cache. Editors also need a page mount on the site.

The issue says "Dry run", although the key is stored.
   Set the transport to "Brevo" in the master data. If it is, look for
   :bash:`WEBCON_NEWSLETTER_FORCE_DRYRUN` on the server.

A page is missing in step 2.
   The list of records that were left out names the reason. See :ref:`editor-left-out`.

An issue stays "Scheduled" although it was sent.
   The command :bash:`webcon-newsletter:sync-status` does not run.

The hand-over ended "Unclear".
   Press :guilabel:`Look in Brevo`. Do not create the campaign by hand.

A form is listed as "Configured twice".
   Powermail's own double opt-in is on for this form. Switch it off. As long as both are on, no sign-up is
   made, so that nobody gets two mails to confirm.

Visitors get no confirmation mail.
   Look into the list of sign-ups that did not go through. If the sign-up is not there, look into the log
   of sent mails in Brevo and into the spam folder.

Messages of a form are in English on a page in another language.
   The messages of Powermail and of the Form Framework come from the language packs of TYPO3, not from this
   extension. Install them, for each language of the site, and flush the cache:

   .. code-block:: bash

      vendor/bin/typo3 language:update de hu zh
      vendor/bin/typo3 cache:flush

The preview looks different from Outlook.
   The preview is a browser. Use the :ref:`client tests <client-tests>`.
