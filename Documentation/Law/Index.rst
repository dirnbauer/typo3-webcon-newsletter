.. _law:

=======================
Data protection and law
=======================

.. warning::

   **This is no legal advice.** The tables show which duties the extension has in mind and where it puts
   them, so that a lawyer can check a concrete list. Which rules apply depends on where you are
   established and where your recipients live. The statutes were read in December 2026.

Duties and where they appear
============================

Germany
-------

=====================================================  =============================  =====================
Duty                                                   Source                         Where it appears
=====================================================  =============================  =====================
Prior express consent to advertising by e-mail         § 7 (2) no. 2 UWG              Double opt-in, consent
                                                                                      statement in step 4
A valid address to stop the mails in every mail        § 7 (2) no. 3 c UWG            Link to unsubscribe,
                                                                                      address for replies
Sender and commercial character are not hidden         § 6 (1), (2) DDG               Sender, hint in step 1
Information about the provider                         § 5 (1) DDG                    Imprint page, footer
Data of business letters of a GmbH                     § 35a (1) GmbHG                Footer
Consent before opens and clicks are tracked            § 25 (1) TDDDG                 Decision on tracking
=====================================================  =============================  =====================

Austria
-------

=====================================================  =============================  =====================
Duty                                                   Source                         Where it appears
=====================================================  =============================  =====================
Prior consent to advertising by e-mail                 § 174 (3) TKG 2021             Double opt-in, consent
                                                                                      statement in step 4
No hidden sender, an address to stop the mails         § 174 (5) TKG 2021             Sender, footer
Information about the provider                         § 5 (1) ECG                    Imprint page, footer
Data of business letters                               § 14 (1) UGB                   Footer
Media owner and publisher in recurring media           § 24 (3) MedienG               Footer
Address of the disclosure                              § 25 (1) MedienG               Link "Disclosure"
Consent before data are read from a device             § 165 (3) TKG 2021             Decision on tracking
=====================================================  =============================  =====================

Switzerland
-----------

=====================================================  =============================  =====================
Duty                                                   Source                         Where it appears
=====================================================  =============================  =====================
Consent, correct sender, easy way to refuse            Art. 3 (1) o UWG               Double opt-in, sender,
                                                                                      link to unsubscribe
Clear identity and contact address                     Art. 3 (1) s UWG               Imprint page, footer
Information when data are collected                    Art. 19 FADP                   Privacy page
Contract with the processor, data abroad               Art. 9 and 16 FADP             Date of the agreement,
                                                                                      privacy page
=====================================================  =============================  =====================

GDPR
----

Applies in Germany and Austria, and to a Swiss sender whose recipients live in the EU.

=====================================================  =============================  =====================
Duty                                                   Source                         Where it appears
=====================================================  =============================  =====================
Consent by a clear act, for one purpose                Art. 4 (11), 6 (1) a, 7        Box that is never ticked
                                                                                      in advance, purpose
Proof of the consent                                   Art. 7 (1)                     Consent record, record
                                                                                      at Brevo
Withdrawal as easy as the consent                      Art. 7 (3)                     Link in every mail
Information when data are collected                    Art. 13                        Privacy page
Contract with the processor                            Art. 28                        Date of the agreement
=====================================================  =============================  =====================

.. _law-footer:

Required company data
=====================

The law profiles in the master data decide which fields block the hand-over while they are empty.

===================  ===============================================================================
Profile              Fields
===================  ===============================================================================
always               name, street, postcode, city, e-mail
Germany              managing directors or owner; register court and number of a registered company
Austria              media owner, publisher; register court and number of a registered company
Switzerland          nothing more
===================  ===============================================================================

A company counts as registered when its name ends in a legal form such as GmbH or AG, or when one of the
two register fields is filled. Otherwise empty register fields are a warning.

What the extension enforces
===========================

*  No hand-over without a link to unsubscribe in the HTML and in the text version.
*  No hand-over with incomplete company data, without imprint and privacy page, or while nobody has
   decided on tracking.
*  No hand-over to Brevo without the date of the agreement on data processing.
*  No sign-up without a consent record, and nobody is added to a list before the click in the
   confirmation mail.

The consent record
==================

Each sign-up leaves a row in `tx_webconnewsletter_consent`: the address, the lists, the form and the page,
the language, the full text the person saw and a hash of it, the time of the request, of the confirmation
and of the withdrawal.

*  The IP address is not stored, unless you switch on :yaml:`newsletter.signup.storeIp`.
*  Requests nobody confirms lose the address after :yaml:`newsletter.signup.requestLifetimeDays`. This
   needs the command :bash:`newsletter:signup:expire`.
*  Records of withdrawn subscriptions stay as proof. **No command deletes them.** Ask your lawyer how
   long to keep them and delete them after that.

Where personal data go
======================

*  To **Brevo**: addresses from the sign-up, and everything Brevo learns when it sends. Name Brevo in
   your privacy page.
*  To the **AI provider** of nr-llm, only if you use the drafts: the published text of a page or a news
   record. No addresses.
*  To a **testing service**, only if you use one: the mail.

AI-generated pictures
=====================

The wizard embeds the European Commission’s black “AI GENERATED” icon in the lower right of
every picture it generates. A translated disclosure also appears in the alternative text.
Existing source images keep their original treatment. Check those images for disclosure needs
yourself. The mail JPEG is a derivative and does not preserve the provider’s original file metadata.

Article 50(4) of the EU AI Act covers, among other things, images that constitute deepfakes.
The icon is optional and its use alone cannot establish compliance. Review the subject, context
and rights before publishing. See the `Commission’s icon guidance and downloads
<https://digital-strategy.ec.europa.eu/en/policies/eu-icons-labelling-ai-generated-content>`_
and the `Austrian advertising industry’s guidance
<https://www.wko.at/information-consulting/werbung-marktkommunikation/grundsaetze-medien-werbe-kommunikationsbrache-ki-kennzeichnung>`_.
