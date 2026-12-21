.. _editor:

================
Writing an issue
================

:guilabel:`Content > Newsletter > Issues` lists the issues of a site. :guilabel:`New issue` opens the
wizard. It has seven steps, and every step stores what you entered. You can stop at any time and
continue later from the list.

The seven steps
===============

#. **Issue.** Name, occasion, language, date, time of sending, subject, preview text and introduction.
   One issue has one language. Without an introduction of its own, the standard text is used.
#. **Content.** Choose single pages or news, all subpages of a page, a news folder, or a prepared
   selection. Each can be filtered by age. :guilabel:`Collect` shows what was found, and what was left
   out and why. Untick what you do not want. A record that an earlier issue had is not ticked.
#. **Texts.** Title, text, image and order of each item. The text comes from the abstract or the
   description of a page, or the teaser of a news record. With nr-llm installed, AI can draft a text
   from the published page. A draft is used only after you accepted it.
#. **Recipients.** Lists and segments from Brevo, lists to leave out, sender and address for replies.
   You confirm that the contacts agreed to the newsletter. Your name and the time are stored.
#. **Design.** Choose a theme and look at the mail in two widths, light and dark, as plain text and as
   source.
#. **Checks.** What blocks the hand-over, what is a warning, and where to fix it. Send a test mail.
   Brevo sends test mails only to addresses it knows as contacts.
#. **Hand-over.** Approve the issue, then hand it over: as a draft in Brevo, or scheduled for the time
   of sending.

There is no "send now". The earliest time is some minutes away, so there is always a moment to cancel.

Pictures in step 3
==================

The wizard takes the page media or news image first. For a page without media it also checks
visible content elements in reading order. Both the thumbnail and the mail use a central 2:1 crop.
The original file stays unchanged. Clear :guilabel:`Show image` to leave the picture out.

Where a picture is missing, choose :guilabel:`Generate AI image`. The assistant uses the published
headline and up to 1,200 characters of the article to suggest a wide editorial photograph. Each
generation can cost money, even during a Brevo dry run. The temporary preview is private to your
backend account for up to one hour. Clearing the cache removes previews.

Check the subject, add an image description in the language of the issue and choose
:guilabel:`Use image`, :guilabel:`Generate another` or :guilabel:`Discard`. Without a description
the item title is used. Only an accepted picture enters the public upload folder. Removing it
from the issue leaves the file available to other issues and previously delivered mails.

Approval
========

The approval stores the mail as it is. Any later change to content, recipients or design withdraws it,
and the issue has to be approved again. A new time of sending alone does not.

States
======

==================  ====================================================================================
State               Meaning
==================  ====================================================================================
Draft               The issue is being written.
Approved            The mail is fixed and waits for the hand-over.
Being handed over   The call to Brevo is under way.
Unclear             Brevo did not answer in time. :guilabel:`Look in Brevo` finds out whether the
                    campaign exists. Nothing is created twice.
In Brevo            The campaign is a draft or has been suspended. You can schedule it.
Scheduled           Brevo sends it at the time of sending. Until then, :guilabel:`Cancel schedule`
                    suspends the campaign. You can set a new time for the same campaign.
Sent                Brevo reported it as sent. The issue cannot be changed any more. The statistics are
                    read for two weeks.
Failed              Brevo refused the issue. The reason is shown. Continue the issue to correct it.
==================  ====================================================================================

An issue from the dry run has to be handed over again after the site was switched to Brevo.

.. _editor-left-out:

Why a page or a news record is left out
=======================================

*  It is hidden, or not published at the time of sending.
*  It needs a login.
*  It does not exist in the language of the issue.
*  Its page type is not among :yaml:`newsletter.sources.pageDoktypes`.
*  It has no public address. This also happens when the address of the site is not `https`.
*  News: no detail page is set (:yaml:`newsletter.sources.newsDetailPid`).
*  Another selection found it already.

The same rules are checked again right before the hand-over.
