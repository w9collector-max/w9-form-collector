# How W9Collector handles information

This describes the plugin’s behavior for site operators. Adapt your site’s notice to your actual practices, providers, access controls and retention schedule.

## Your WordPress site

The entries database stores submitted information and signed records. New sealed records encrypt the completed PDF, form payload and drawn signature. TIN encryption is enabled by default. Some fields remain readable in database columns, including names, addresses, classifications, email, TIN suffix, timestamps, IP address and browser information where collected. Older records can differ. Invitations also store recipient and tracking information. Limit database, hosting, administrator and backup access.

## What leaves the site

| Action | Destination and information |
| --- | --- |
| Update check | W9Collector.com receives the site URL and plugin version even if reporting is off. |
| Paid license operations | W9Collector.com receives the site URL and license key. When authorized, reporting credentials may be included to link a license. |
| Optional reports | W9Collector.com receives installation credentials, original plan and known activation time. Weekly reports add version and plan status. Tax forms, TINs, signatures and invitation addresses are excluded. |
| Mail | WordPress and the configured mail provider process recipient addresses, requests, reminder links and notifications. Submission notices do not attach the signed PDF. Treat invitation links as confidential. |
| Optional Google reCAPTCHA | The browser loads Google resources. Server verification sends the response token, visitor IP and configured verification secret to Google. Review [Google’s privacy policy](https://policies.google.com/privacy) before enabling. |

Network providers may separately retain logs. [Reporting details](INSTALLATION-REPORTING.md) cover consent changes, identifiers, retention and requests. Declining reporting does not reduce the free allowance.

## Retention

There is no automatic purge of submitted entries. Establish a retention schedule with your adviser. Deletion is held by default. See the retention section in [readme.txt](readme.txt) for releasing an individual record. Account separately for requests, exported files, email and backups. Disabling reports does not erase historical reports or local forms.

For a submitted record, contact the business that requested it. For reporting questions use [W9Collector support](https://w9collector.com/contact/). Do not send tax forms, identification numbers, secrets or keys.
