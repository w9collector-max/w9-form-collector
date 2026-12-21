# W9Collector installation reporting

Reporting introduced in collector 1.12.0 • Direct distribution • December 20, 2026

## What the administrator controls

On a fresh activation, a site administrator can choose **Share weekly reports** or **Keep reporting off** in setup. The choice also appears on Tax Forms entries and requests while unanswered. Ignoring it sends nothing through the reporter. In **Tax Forms → Settings → Optional installation reporting**, check or clear the weekly box and select **Save reporting preference**. This has its own Save button. No email, account or free key is required. All five lifetime submissions are available either way.

Existing off settings remain off. Sites that previously enabled the original one-time report keep just that scope and license linkage. To keep that preference, leave the reporting section alone. To stop it, save the unchecked box. To start weekly reports, explicitly check and save. An upgrade or reactivation does not grant consent. Each multisite subsite makes its own choice.

## Data and retention

- A random installation UUID and secret are stored locally with a site ownership hash for clone detection. The current preference and, on a new decision, its UTC timestamp and notice revision are stored locally. These survive reactivation and file replacement while database options persist. The local secret must stay private.
- The report goes to https://w9collector.com/wp-json/w9fc-license/v1/installations/report over HTTPS. It contains only the UUID, secret, first opt-in plan and original activation timestamp if known, plus plugin version and current free/licensed status for weekly participants. The server keeps a hash of the secret. The original plan is captured once. A current paid claim cannot create a verified conversion.
- Reports exclude W-9, W-8BEN and W-8BEN-E contents, SSNs, EINs, foreign TINs, contractors, signatures, documents, admin emails, usage counts and site URLs. Reporting uses its own user agent. As in earlier releases, separate license calls use a site URL and license key, plus reporting credentials only when allowed. Separate update checks send site URL and version regardless of this choice. They are not used as installation reports.
- The server sees the network IP. The reporting limiter stores an hourly keyed digest with a one-to-two-hour lifetime. Expired buckets are removed on requests in batches and by daily maintenance. No raw IP column exists in the reporting tables. Hosting, proxy, backup and security logs are separate.
- The central server keeps only the latest activity snapshot per reporting ID. A new report replaces it. Daily maintenance deletes snapshots older than 90 days. Delayed WordPress cron can delay cleanup. The original ID, secret hash, original status, activation and first-report times and first verified license reference and time have no automatic expiry. These preserve historical cohorts until review or approved deletion. Turning reporting off stops future reports and linkage. It cannot recall a request already sent. For a privacy request, contact [W9Collector](https://w9collector.com/contact/) with the ID in Settings. Never send a secret, license key or tax form.

