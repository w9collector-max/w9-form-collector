# Security and recovery

## Report a concern privately

Contact [W9Collector](https://w9collector.com/contact/) with the plugin version, affected feature, expected behavior and a redacted description. Ask for a private follow-up channel. Keep sensitive details out of public issues. Never send real submissions, invitation links, site credentials, license keys or configuration secrets.

## Operator checklist

- Use HTTPS and current patched software. Restrict administrator accounts and protect them with multifactor authentication. Entry administration requires the WordPress manage_options capability. Treat revealed TINs, PDFs, CSV files and screenshots as confidential.
- Require login by default. Independently confirm signer identity and authority even when using authenticated accounts. Guest access changes who can reach all three forms.
- Disable page caching, session recording and request-body logging on tax forms. Prevent analytics from recording invitation URLs. Check proxy settings, email recipients and anti-spam controls.
- Keep database backups encrypted. Securely preserve the exact site URL, AUTH_SALT and SECURE_AUTH_SALT separately from the database. The plugin derives its encryption key from these values. Changing them can prevent decryption. Test restoration in isolation before migration, domain changes or salt rotation.
- To verify recovery, restore the matching configuration and database in an isolated environment with outbound mail disabled. Open a fictional signed PDF and verify its contents. If recovery fails, preserve the originals and investigate before making further changes.
- The built-in updater verifies signed metadata and compares the package with its expected SHA-256. Install manual updates only from a trusted release and compare the published hash. Preserve a working backup.

Encryption does not protect a record after an authorized download or prevent a compromised administrator from accessing it. Review [data handling](PRIVACY.md) before production use.
