# Newsletter for TYPO3 and Brevo

An editor puts a newsletter issue together from pages and news of the site, in seven steps. TYPO3
renders it in the theme of the site, checks it and hands it to [Brevo](https://www.brevo.com/) as a
campaign. Brevo sends it. Visitors sign up with the TYPO3 Form Framework, Powermail or femanager.

**Version 0.1.0 is in development and has not been released.** Brevo confirmed delivery of one
scheduled campaign to a single internal test address. The same address completed double opt-in
and received a test mail from the wizard. The [test notes](Documentation/Introduction/Index.rst)
describe which steps still need a live check.

## What it does

- Collects single pages, everything below a page, news folders, or selections prepared in TypoScript
- Produces public image crops before rendering, including the first backend preview
- Lets editors review missing pictures and alt text directly in step 5 and change themes without leaving the preview
- Renders HTML and plain text in fifteen colour themes, light and dark
- Runs 24 checks before the approval and again before the hand-over
- Creates the campaign in Brevo, schedules it, reads state and statistics
- Takes sign-ups with Brevo's double opt-in and keeps a record of each consent
- Speaks English, German, Chinese and Hungarian

Brevo runs in dry-run mode by default. The environment variable
`WEBCON_NEWSLETTER_FORCE_DRYRUN=1` locks an installation to it. AI requests are separate.
Asking for a summary, picture or description sends published content to the configured provider and may incur costs.
With vision enabled, requesting a picture also requests a description of its crop in the issue language.
An editor must review and accept each draft before it enters the mail. A description belongs to one
newsletter item and leaves the original file metadata intact. Private drafts expire after one hour.

## Send a single proof in step 6

In the TYPO3 Development context, an administrator can enable a separate test button.
Set these environment variables in the local PHP process to use Brevo.

| Variable | Example |
| --- | --- |
| `WEBCON_NEWSLETTER_PROOF_SITE` | `demo` |
| `WEBCON_NEWSLETTER_PROOF_USER` | `editor@example.org` |
| `WEBCON_NEWSLETTER_PROOF_ORIGIN` | `https://www.example.org` |
| `WEBCON_NEWSLETTER_PROOF_KEY_FILE` | `/run/secrets/newsletter-brevo` |

The verified sender is the only recipient. After confirmation, TYPO3 sends one transactional
email via Brevo. The normal dry-run test, campaign, approval, contacts and lists stay unchanged.
A proof does not satisfy the campaign test requirement. Allow one minute between attempts.

TYPO3 checks the public JPEG and PNG crops under `/fileadmin/newsletter/proofs/` on the
configured origin. It uses each crop's SHA-256 digest and a lowercase jpg or png extension.
Set `WEBCON_NEWSLETTER_PROOF_UPLOADER` to an absolute executable path to publish missing
images automatically. The executable receives one JSON object on standard input, mapping
each missing filename to its base64-encoded bytes. It has 30 seconds to publish the files.
Keep upload credentials in the local deployment environment, outside the database and Git.

Only a 404 triggers an upload. The publisher must leave existing files intact and exit zero on
success. TYPO3 downloads each new file again and compares the bytes before contacting Brevo.
Without a publisher, only proofs with all images already available can be sent.

For Gmail SMTP use `WEBCON_NEWSLETTER_GMAIL_SITE`, `WEBCON_NEWSLETTER_GMAIL_USER`,
`WEBCON_NEWSLETTER_GMAIL_ORIGIN` and `WEBCON_NEWSLETTER_GMAIL_PASSWORD_FILE` with a
[Google app password](https://support.google.com/accounts/answer/185833). Gmail proofs
embed the crops. Configuring the Brevo proof site takes precedence and disables Gmail.

Store the API key or password in a private file outside the web root and version control.
Keep it out of SQL exports. The forced dry-run lock disables both delivery options.

## Requirements

TYPO3 14.3 and PHP 8.4. Optional: Desiderio (themes and status pages), News, Powermail, femanager,
nr-vault (keeps the API key encrypted), nr-llm (AI drafts), Scheduler.

## Start

```bash
composer require webconsulting/webcon-newsletter
vendor/bin/typo3 extension:setup
```

Add the site set `webconsulting/webcon-newsletter` to a site, then open
**Content > Newsletter > Master data**. It lists what is missing.

## Documentation

| Topic | |
| --- | --- |
| Set up | [Installation](Documentation/Installation/Index.rst), [Brevo account](Documentation/Brevo/Index.rst), [Master data](Documentation/MasterData/Index.rst), [Prepared selections](Documentation/Presets/Index.rst), [Permissions](Documentation/Permissions/Index.rst), [Commands](Documentation/Commands/Index.rst) |
| Use | [Writing an issue](Documentation/Editor/Index.rst), [Client tests](Documentation/ClientTests/Index.rst), [Sign-up](Documentation/Signup/Index.rst), [Data protection and law](Documentation/Law/Index.rst), [Troubleshooting](Documentation/Troubleshooting/Index.rst) |
| Extend | [Developers](Documentation/Developer/Index.rst), [Languages](Documentation/Languages/Index.rst) |
| Before you go live | [The first issue](Documentation/Brevo/Index.rst), [Checklist before the first real sign-up](Documentation/Signup/RealAccountChecklist.rst) |

Changes are in the [changelog](CHANGELOG.md). Report security problems as described in
[SECURITY.md](SECURITY.md).

## Thanks

To Sebastian Mendel (Lufox) for nr-llm and nr-vault.

## Licence

GPL-2.0-or-later, see [LICENSE](LICENSE). Copyright (C) 2026 webconsulting GmbH.

The extension gives no legal advice.
