.. _client-tests:

============
Client tests
============

:guilabel:`Content > Newsletter > Client tests` shows how an issue holds up in mail programs. It needs
the permission "Use the client tests".

Built-in checks
===============

They run on the server, cost nothing and send nothing: size, links, images, contrast in light and dark,
headings, language and the plain text version. They read the code of the mail. They cannot see how a mail
program draws it.

Real mail programs
==================

A testing service opens the mail in many programs and shows a picture of each. The extension works with
every provider that gives you an address to send tests to:

#. Open an account at a provider. You book and pay there.
#. Add the address for tests as a contact in Brevo, because Brevo sends tests only to contacts.
#. Enter the address and the page with the reports in the master data, group "Brevo", under the testing
   service.
#. Choose an issue in the module and press :guilabel:`Send to the testing inbox`. Open the report at
   the provider some minutes later.

In the dry run the button shows an example report. Its pictures are drawings, marked as examples.

Two providers are listed with a price and the day it was read. Prices change: the page of the provider
counts. No provider was booked or tried for this version, and there is no connection to the programming
interface of a provider. A developer can add one, see :ref:`developer-client-test`.
