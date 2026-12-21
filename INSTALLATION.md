# Install and test W9Collector

## Prepare the site

Use a supported, patched WordPress and PHP environment meeting the minimums in the readme. Enable HTTPS, OpenSSL, zlib and iconv for accented Western characters. Confirm outbound email and scheduled WordPress tasks work. Exclude form pages from caching, session replay and request-body logging. Review [security](SECURITY.md) and [data transfers](PRIVACY.md).

## Install

1. Back up the site before upgrading. Test on an isolated site with fictional records. A different site URL can affect decryption.
2. In **Plugins → Add New Plugin → Upload Plugin**, choose the installable ZIP. Click **Install Now**, then **Activate**. For a manual upgrade, replace the existing plugin after verifying the version. Keep its original folder name.
3. In setup, open the W-9 page and settings. In **Tax Forms → Settings**, check all page links. If a page is missing, use the page creation controls or add its [shortcode](README.md) in a Shortcode block on a separate page. Avoid duplicate forms.
4. Keep login required unless you have reviewed guest access for all three forms. Give invited signers an appropriate account and a way to sign in. Check access while signed out.
5. Verify notification recipients and the bundled PDF templates. No template upload is needed. If a replacement fails validation, restore the bundled template and save. Configure optional reCAPTCHA only after reviewing its data transfers.
6. Choose whether to share weekly reports. To change this later, use **Optional installation reporting → Save reporting preference**. Paid users can enter their key in the license settings.

## Verify before launch

Use a private test installation. Successful test submissions count toward its allowance. Send a request from **Tax Forms → Requests** to a test inbox. Follow the original link through login, submit fictional details, then confirm the request is fulfilled. Open the linked entry, inspect the signed PDF and check receipts. Repeat for each supported form you intend to use. Test that a non-administrator cannot view the entry. Never use a real person's TIN for testing.

If a message is missing, check spam and WordPress mail delivery. For delayed reminders check the plan, reminder settings and WP-Cron. For a missing PDF, review the selected template, text fit and PHP extensions. Preserve existing records if troubleshooting.

## Updates

Use **Tax Forms → Settings → Updates → Check for updates now** and the usual WordPress update screen. After an upgrade, confirm existing records open, page links resolve, preferences persist and the license still shows the expected plan. If an upgrade fails, restore a matched backup of files, database and configuration. Contact [support](https://w9collector.com/contact/) with sanitized details.
