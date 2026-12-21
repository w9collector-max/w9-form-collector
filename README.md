# W9Collector for WordPress

When a bookkeeper asks which vendors still owe you a W-9, open **Tax Forms → Requests**. See which invitations are pending, remind a vendor or open a fulfilled request to review the submission.

**Version 1.12.1** · WordPress 6.0+ · PHP 7.4+ · HTTPS · OpenSSL and zlib

## Try the workflow

1. Install the **w9-form-collector.zip** asset from the repository’s latest release. Follow the [installation guide](INSTALLATION.md) before collecting real information.
2. Send a request to a test inbox you control. The recipient follows the link, logs in by default, completes the form and draws a signature.
3. Check the request status, review the entry and download the PDF. A manual reminder is available for a pending request.

The standard plugin includes **five completed submissions per installation**, shared across all forms for the lifetime of the installation. Requests do not count. No free key or reporting consent is needed. [Paid plans](https://w9collector.com/pricing/) add capacity and automatic reminders.

## Check form coverage first

| Form | WordPress shortcode | Coverage |
| --- | --- | --- |
| W-9 | `[w9_form]` | March 2024 template. Includes LLC subtype, line 3b and applied-for notation. |
| W-8BEN | `[w9collector_w8ben]` | October 2021 individual form. Line 9 and 10 claims require a supplied TIN in this workflow. |
| W-8BEN-E | `[w9collector_w8bene]` | October 2021 corporate cases only. Active NFFE or Passive NFFE without substantial U.S. owners or controlling U.S. persons. |

For entity treaty claims, branches, GIINs, owner disclosure, other unsupported statuses or text that cannot fit or render, use a separate appropriate process. Never shorten a legal name to fit. The plugin cannot verify identity, signing authority, tax classification, eligibility or the accuracy of a TIN. Review the workflow with a qualified adviser. No IRS approval is claimed.

## Before inviting anyone

Read [security and recovery](SECURITY.md), [data handling](PRIVACY.md) and [optional reporting](INSTALLATION-REPORTING.md). Keep the site's encryption settings recoverable. Downloaded PDFs can contain full tax IDs.

[Product](https://w9collector.com/) · [Support](https://w9collector.com/contact/) · [Release history](CHANGELOG.md) · [License and template sources](NOTICE.md)
