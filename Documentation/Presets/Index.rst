.. _presets:

=====================================
Prepared selections (TypoScript)
=====================================

An integrator can prepare selections that editors only tick in step 2 of the wizard. They belong to
the TypoScript of the site, for example in :file:`config/sites/<site>/setup.typoscript` or in a site
set. The frontend does not use them.

.. code-block:: typoscript
   :caption: config/sites/<site>/setup.typoscript

   plugin.tx_webconnewsletter.settings.presets {
     # All pages below page 512, two levels deep, that are newer than 30 days.
     latestArticles {
       label = Articles of the last 30 days
       source = pages
       mode = container
       uids = 512
       depth = 2
       age = 30
       direction = newer
     }

     # Two news folders, everything since the last monthly issue.
     pressAndProduct {
       label = Press and product news
       source = news
       mode = container
       uids = 640,641
       age = 31
       direction = newer
     }

     # Pages that are part of every issue.
     evergreen {
       label = Always included
       source = pages
       mode = fixed
       uids = 77,78
     }
   }

=============  =====================================================================================
Key            Meaning
=============  =====================================================================================
`label`        Text for the editor, or a label reference. Without it, the key is shown.
`source`       Identifier of a content source: `pages`, `news`, or :ref:`your own <developer-source>`.
`mode`         `fixed`: the uids are the records. `container`: the uids are pages whose content is
               collected. Default: `fixed`.
`uids`         Uids, separated by commas.
`depth`        Levels below the uids, 1 to 4. For news folders, 0 means without subfolders. Default: 1.
`age`          Age in days, counted from the date of the issue. Empty: no filter.
`direction`    `newer` or `older` than the age. Default: `newer`.
other keys     Handed to the content source as options.
=============  =====================================================================================

A preset with an unknown source, or whose pages are all gone, is shown as "Not available".
