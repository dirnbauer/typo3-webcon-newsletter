.. _permissions:

=====================
Roles and permissions
=====================

An editor needs in the backend group:

*  the modules :guilabel:`Content > Newsletter` and :guilabel:`Issues`
*  write access to the tables "Newsletter issue", "Newsletter item" and "Newsletter log"
   (`tx_webconnewsletter_issue`, `tx_webconnewsletter_item`, `tx_webconnewsletter_log`)
*  the right to edit content on the folder that holds the issues, and a page mount on it

The group field "Custom module options" offers four more permissions under "Newsletter":

===============================  =========================  =================================================
Permission                       Key                        Without it
===============================  =========================  =================================================
Approve issues                   `approve`                  An editor prepares issues and sends test mails.
Hand issues over to Brevo        `handover`                 An approved issue stays in TYPO3.
Edit the master data             `masterdata`               The module "Master data" cannot be used.
Use the client tests             `clienttests`              The module "Client tests" cannot be used.
===============================  =========================  =================================================

Administrators have all of them.

A usual split: editors have none of the four, the person responsible for the newsletter has `approve`,
`handover` and `clienttests`, and an administrator looks after the master data.

With :yaml:`newsletter.approval.fourEyes` the person who edited an issue last cannot approve it.

The API key is read in the name of the backend user who stored it. Nobody else needs a right to it in
nr-vault. If that account is deleted, enter the key again.

The modules work in the live workspace only. An issue has an effect outside TYPO3, and Brevo knows no
workspaces. Content that exists only in a workspace is never collected.
