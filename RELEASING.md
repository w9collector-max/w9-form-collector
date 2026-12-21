# Publish a release

1. Keep the contents of this directory at the repository root. Confirm readme.txt, README.md, the PHP header and VERSION constant agree. Check the changelog, license and template sources. Use the GitHub topic `wordpress-plugin` for Hub2WP discovery.
2. Run `python3 tools/package.py` from a clean checkout. The allowlist excludes repository tooling. Review changes to the allowlist whenever adding runtime files. Check PHP syntax and test the generated ZIP on WordPress before release.
3. Verify clean installation and a backed-up upgrade. Exercise each form using fictional data, request fulfillment, the sixth free submission limit, a test license, optional reporting choices, PDF recovery and a signed update. Check the retained settings and older records.
4. Tag the tested commit with v followed by the version. Attach dist/w9-form-collector.zip and its checksum to the GitHub release. Use the same bytes everywhere. Publish the release ZIP as the download, since automatic GitHub source archives can have different folder names.
5. Check every download link and compare downloaded hashes. Verify that the release version and update offered to an older test installation match. Keep rollback files private.
