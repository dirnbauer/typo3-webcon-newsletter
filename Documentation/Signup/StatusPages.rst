.. _signup-pages:

============
Status pages
============

A sign-up ends on one of seven pages. Create them with Desiderio and this command:

.. code-block:: bash

   vendor/bin/typo3 newsletter:pages:seed --site=<identifier>

================  ====================================  ==========================================================
Page              Path                                  Reached from
================  ====================================  ==========================================================
`pending`         `/newsletter/check-your-inbox`        every form
`confirmed`       `/newsletter/confirmed`               the link in the confirmation mail
`already`         `/newsletter/already-subscribed`      the same link, opened again
`expired`         `/newsletter/link-expired`            a link that is too old or damaged
`unsubscribed`    `/newsletter/unsubscribed`            a link you can place in Brevo
`preferences`     `/newsletter/preferences`             a link you can place anywhere
`error`           `/newsletter/error`                   a form, while the configuration is wrong
================  ====================================  ==========================================================

Editors change the texts like those of any page. The pages are out of menus, search and the sitemap.

You can use pages of your own: choose them in the master data, or in :yaml:`newsletter.signup.pages.*`. If no page is
chosen, the page with the path above is used. If there is none, the extension answers with a plain page that has the
same text. A visitor never ends on a dead link.

No address and no token appears on these pages or in their URLs. The link from the mail leads to
:file:`/_newsletter/confirm`, which checks it and redirects. Make sure that no proxy in front of TYPO3 caches this path.

In the dry run the page "Check your inbox" has a button that takes the place of the mail, so the whole way can be
walked.
