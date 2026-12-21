.. _brevo:

=============
Brevo account
=============

These things happen in Brevo, not in TYPO3. Names of menus may differ from what you see.

#. **Account.** Register, and complete the company data. Brevo reviews new accounts before they may
   send.
#. **Agreement.** Conclude the agreement on data processing with Brevo. Enter its date in the master
   data.
#. **Sender.** Create the sender, for example "Newsletter" with an address of your domain, and
   authenticate the domain with the DNS records Brevo shows. An issue with a sender or a domain that
   is not ready cannot be handed over.
#. **Lists.** Create at least one list for subscribers. You can also do this in the master data with
   :guilabel:`Create a list in Brevo`.
#. **Tracking.** Decide whether Brevo may count opens and clicks. If not, switch it off in Brevo. Then
   enter the decision, and the day somebody checked it, in the master data. Brevo has no switch for
   this in its interface for programs, so TYPO3 cannot do it or look it up.
#. **Template for the confirmation mail**, one per language. See below.
#. **API key.** Create one under "SMTP & API", for TYPO3 only.

.. _brevo-key:

The API key
===========

With nr-vault installed, enter the key in the master data. It is stored encrypted under
`site:<site>:webcon_newsletter_brevo`, and the site settings hold only this name and the backend user
who stored it. No screen shows the key again.

Without nr-vault, set the environment variable :bash:`BREVO_API_KEY` on the server. Desiderio reads
the same name.

The vault comes first. If the settings name a vault entry that cannot be read, the environment
variable is not used, so a mistake is seen.

Then set :guilabel:`Transport` to "Brevo" and press :guilabel:`Test connection`.

.. note::

   "Brevo" without a key is no silent dry run: the hand-over is refused and names the missing key.

.. _brevo-doi-template:

The template for the confirmation mail
======================================

The confirmation mail of the double opt-in is a template in Brevo. Each language of the site needs
one. Start from the double opt-in template Brevo offers, because it contains the confirmation link.
Then enter its number in the master data, group "Sign-up".

The mail asks for the confirmation and shows your company data. It holds no advertising.

.. tabs::

   .. group-tab:: English

      **Please confirm your subscription**

      Somebody entered this address for our newsletter. If it was you, confirm it with the button.
      If it was not you, ignore this mail. Then nothing happens.

      Button: Confirm the subscription

   .. group-tab:: German

      **Bitte bestätigen Sie Ihre Anmeldung**

      Diese Adresse wurde für unseren Newsletter eingetragen. Wenn Sie das waren, bestätigen Sie es
      mit der Schaltfläche. Wenn nicht, ignorieren Sie diese E-Mail. Dann passiert nichts.

      Schaltfläche: Anmeldung bestätigen

   .. group-tab:: Chinese

      **请确认您的订阅**

      有人使用此地址订阅了我们的新闻通讯。如果是您本人，请点击按钮确认。如果不是，请忽略此邮件，不会有任何后续。

      按钮：确认订阅

   .. group-tab:: Hungarian

      **Kérjük, erősítse meg feliratkozását**

      Ezt a címet megadták a hírlevelünkhöz. Ha Ön volt, erősítse meg a gombbal. Ha nem, hagyja
      figyelmen kívül ezt a levelet. Ekkor nem történik semmi.

      Gomb: Feliratkozás megerősítése

.. _brevo-first-issue:

The first issue on a real account
=================================

Use a separate list with your own addresses only. Check the recipients in the saved Brevo draft
before you schedule it.

If Brevo refuses campaign tags on your plan, the extension puts the issue's unique identifier
at the end of the internal campaign name. Leave it there so TYPO3 can find the draft if a
response gets lost. The identifier does not appear in the subject.

In the live test, Brevo initially reported no contacts when creating a campaign, even though
the new list already showed its subscriber. If this happens, check the list membership and
wait a few minutes before trying again with the same list.

#. Create a list that holds two or three addresses of your own.
#. Build a short issue, send a test mail to yourself and read it on a phone and on a computer.
#. Check in the received mail that the link to unsubscribe works and that the headers
   `List-Unsubscribe` and `List-Unsubscribe-Post` are there. Enter the day in the master data.
   Until then the hand-over to Brevo is blocked.
#. Hand the issue over as a draft only. Look at it in Brevo: subject, sender, lists, content.
#. Schedule it. Cancel the schedule once and check that Brevo marks the campaign as suspended.
   The previous send time may still be visible.
#. Schedule it again, let it arrive and run the command :bash:`webcon-newsletter:sync-status`.
   The issue changes to "Sent".
