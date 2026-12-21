=== W9Collector – W-9 and W-8 Forms for WordPress ===
Contributors: w9collector
Tags: w9, w8ben, w8bene, vendor onboarding, tax forms
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 1.12.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Request signed tax forms from contractors, check who has replied and download completed PDFs from your WordPress dashboard.

== Description ==
Send a tracked email request for a W-9, W-8BEN or supported W-8BEN-E. Review incoming records under Tax Forms, send manual reminders and download individual PDFs. Automatic reminders require an active plan.

Five completed submissions total per installation across all forms. Sending invitations does not use the allowance. A subscription adds capacity to the standard plugin. See https://w9collector.com/pricing/ for plans.

== Installation ==
1. Use an HTTPS site with OpenSSL and zlib. Start with a private test installation.
2. Go to Plugins > Add New Plugin > Upload Plugin. Install the customer ZIP and activate.
3. Open Tax Forms > Settings. Review page links, login, email recipients and templates.
4. Test with fictional information before inviting vendors. See INSTALLATION.md for steps.

== Frequently Asked Questions ==
= Which forms are supported? =
Use [w9_form], [w9collector_w8ben] and [w9collector_w8bene] on separate pages. W-8BEN-E support is limited to certain corporations. Check README.md before using the forms.

= Is a free key required? =
No. Weekly installation reporting is optional. Update checks separately send site URL and version. Read PRIVACY.md before activation.

= Where do I get help? =
Use https://w9collector.com/contact/ without sending tax data or credentials.

== Changelog ==
= 1.12.1 =
Updated distribution documentation, license and display name. No changes to form handling or plan limits.
= 1.12.0 =
Added optional weekly installation reports.

== Retention and release ==
No automatic entry purge. Deletion is locked by default. After confirming retention obligations and holds have ended, a site developer can use the w9fc_retention_release filter (default false, entry ID, created_at) to allow deletion only for approved entry IDs. An authorized administrator must complete deletion. See PRIVACY.md for backups and related records.
