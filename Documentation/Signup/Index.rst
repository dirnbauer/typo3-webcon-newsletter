.. _signup:

=======
Sign-up
=======

Three kinds of forms lead to one service:

*  :ref:`TYPO3 Form Framework <signup-form-framework>`, with the newsletter elements of Desiderio
*  :ref:`Powermail <signup-powermail>`
*  :ref:`femanager <signup-femanager>`, a checkbox in the registration and the profile

What happens after a sign-up
============================

#. TYPO3 writes a consent record: address, lists, form, page, language and the text the person saw.
#. TYPO3 asks Brevo to send the confirmation mail. It never adds a contact to a list itself.
#. The visitor lands on the page "Check your inbox".
#. The person opens the link in the mail. Brevo adds the contact to the list and sends the browser back to
   the site, to the path :file:`/_newsletter/confirm`.
#. TYPO3 marks the record as confirmed and redirects to the page "confirmed".

Every request to Brevo at this point ends after three seconds at most. If Brevo does not answer, the
request waits and is sent again by itself.

.. _signup-privacy:

Why nobody reads "already subscribed" right after a form
========================================================

Anybody can type any address into a form. If the answer were "already subscribed" or "blocked", a stranger
could find out who reads your newsletter. So the answer to a form is always the same page, "Check your
inbox": for a new address, a subscribed one, a blocked one, and while Brevo does not answer.

"Already subscribed" appears in two places only: after a click on a link in a mail, and in the profile of a
member who is logged in. In both cases the person has shown that the address is theirs.

The page "Check your inbox" names a contact, for people whose mail never comes. An invalid address and a
missing consent are shown at the field, because they say nothing about other people. A fault in the
configuration leads everybody to the page "Something went wrong".

Limits
======

One address gets one mail in ten minutes and five requests a day. One client can send twenty requests an
hour. Put a captcha on public forms as well.

Lists
=====

The list is chosen per form. Where nothing is chosen, the default from the master data is used
(:yaml:`newsletter.signup.listIds`, then :yaml:`newsletter.brevo.defaultListIds`). A sign-up to a list that does
not exist is refused. It never creates one.

The master data show all forms that sign up for the newsletter, each with its page, its list and whether it is
ready.

.. toctree::
   :maxdepth: 1

   FormFramework
   Powermail
   Femanager
   StatusPages
   RealAccountChecklist
