# Newsletter for TYPO3

Puts a newsletter issue together from pages and news records, renders it in the site's theme, checks
it and hands it to Brevo as a campaign. Brevo sends it.

Without an API key nothing leaves the installation: the dry-run transport is the default, and the
environment variable `WEBCON_NEWSLETTER_FORCE_DRYRUN=1` locks an installation to it.

Under development, not released.
