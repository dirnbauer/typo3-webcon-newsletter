.. _signup-form-framework:

====================
TYPO3 Form Framework
====================

This needs Desiderio. Its finisher `BrevoContact` hands the double opt-in to this extension on every site that
has the set `webconsulting/webcon-newsletter`.

Ready-made elements
===================

These content elements of Desiderio contain the sign-up form. Place one on a page, and it works:

*  Newsletter Signup, Newsletter Inline, Footer Newsletter
*  Waitlist Signup, Hero Startup, Hero Form
*  Footer Mega, when the field "Newsletter Label" is filled

A form of your own
==================

Add the finisher to the form definition. The identifier of the form has to start with `desiderio-`, because the
finisher of Desiderio leaves all other forms alone.

.. code-block:: yaml
   :caption: my-form.form.yaml

   identifier: desiderio-my-form
   finishers:
     -
       identifier: BrevoContact
       options:
         emailField: email
         doubleOptIn: true
         consentField: newsletter
         listIds: '12'

`consentField`
   Identifier of a checkbox. The sign-up happens only when it is ticked, and its label is stored as the text of
   the consent. Leave it out when the form has no other purpose: then sending it is the consent, and the texts of
   the content element and of the button are stored.

`listIds`
   Lists of this form. Leave it out for the default list.

The form appears in the list in the master data when it is on a page, is not hidden, and has the finisher with
:yaml:`doubleOptIn: true`.
