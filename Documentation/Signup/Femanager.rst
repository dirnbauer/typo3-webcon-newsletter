.. _signup-femanager:

=========
femanager
=========

Add the set `webconsulting/webcon-newsletter-femanager` to the site. It needs the set
`webconsulting/desiderio-members` of Desiderio, because the checkbox is built from its components. The checkbox then
stands in the registration and in the profile. It is never ticked in advance and never required. Its label is the
consent text of the master data.

=================================  =================================================================================
The member                         What happens
=================================  =================================================================================
registers with the box ticked      The sign-up is sent once the registration is finished. The person first confirms the
                                   account, then the newsletter. These are two mails for two purposes.
ticks the box in the profile       The sign-up is sent, and Brevo sends the confirmation mail.
unticks it                         The address is taken off the lists of its consent record.
changes the e-mail address         The old address is taken off, and the new one is asked to confirm.
deletes the account                The newsletter ends with it. The page says so before the account is deleted.
=================================  =================================================================================

The profile shows the state as Brevo knows it: "Subscribed", "Confirmation pending" or "Not subscribed".

Lists for members can differ from the default: :yaml:`newsletter.signup.femanagerListIds`.

A user model of your own
========================

Extbase maps one class to the user of femanager. This extension registers its own only if no other is registered. If
your project has one, use the trait in it:

.. code-block:: php

   use Webconsulting\WebconNewsletter\Domain\Model\NewsletterFieldTrait;

   class User extends \In2code\Femanager\Domain\Model\User
   {
       use NewsletterFieldTrait;
   }
