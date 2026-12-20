# Changelog

All notable changes to `webconsulting/webcon-newsletter` are documented in this file. The format
follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project adheres to
[Semantic Versioning](https://semver.org/).

## [Unreleased]

Planned as 0.1.0, the first release. Nothing was tested with a live Brevo account or in real mail
programs.

### Added

- Modules "Issues", "Master data" and "Client tests" under "Content > Newsletter".
- A wizard that writes an issue in seven steps, with a four-eyes approval if wanted.
- Content sources for pages and news, prepared selections in TypoScript, and an interface for own
  sources.
- An e-mail built from Fluid components with fifteen colour themes in light and dark, and a plain text
  version.
- 24 checks before the approval and the hand-over, among them the link to unsubscribe, company data per
  law profile (Germany, Austria, Switzerland), links, images and size.
- Hand-over to Brevo as a campaign, scheduling, cancelling, state and statistics. The dry run is the
  default and makes no request.
- Sign-up with Brevo's double opt-in for the TYPO3 Form Framework (with Desiderio), Powermail and
  femanager, with a consent record, seven status pages, retries and error codes.
- AI drafts for texts and missing images with nr-llm. Editors review drafts before use.
  Page media and visible content images take precedence. Generated images carry the EU
  “AI GENERATED” icon and a translated disclosure in their alternative text.
- The API key in nr-vault, or in an environment variable.
- Commands `newsletter:signup:retry`, `newsletter:signup:expire`, `newsletter:pages:seed`,
  `newsletter:powermail:seed`, `webcon-newsletter:sync-status` and
  `webcon-newsletter:clean-dry-run`.
- All labels in English, German, Chinese and Hungarian.
- Documentation.
