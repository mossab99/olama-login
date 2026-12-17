# Deployment and acceptance gate

## Contabo deployment

The Deploy Olama Login Plugin to Contabo workflow runs automatically on every push to main or manually from Actions on main. It calls release.yml to lint PHP 8.2 and 8.4, run unit tests, check JavaScript and build a ZIP and SHA-256 checksum. Running Verify and package Olama Login manually only builds the artifact. Pull requests run tests only.

Before pushing, configure the [production environment](https://docs.github.com/en/actions/how-tos/deploy/configure-and-manage-deployments/manage-environments-for-deployment) in mossab99/olama-login. Use a required reviewer if you want approval before each deployment. Set these environment or repository values under Settings → Secrets and variables → Actions.

| Kind | Name | Value |
|---|---|---|
| Secret | SERVER_IP | Server IPv4 address or DNS host for SSH on port 22 |
| Secret | SSH_PRIVATE_KEY | Dedicated noninteractive OpenSSH private key with matching authorized public key |
| Secret | SSH_KNOWN_HOSTS | Complete OpenSSH known_hosts entry for the exact SERVER_IP host. Verify the host key through the Contabo console before saving. A fingerprint alone is insufficient. |
| Variable | WP_PLUGINS_DIR | Absolute CloudPanel WordPress directory ending in /wp-content/plugins without a trailing slash. Confirm the correct LMS document root. |
| Variable | SSH_USER | Defaults to root per the existing workflow. Prefer a dedicated account with sufficient permissions. |
| Variable | WP_FILE_OWNER | Defaults to www-data:www-data. Confirm the CloudPanel site owner and group. |

The server needs Bash, unzip, sha256sum and GNU coreutils. The SSH account must be able to set the selected ownership and write to both the plugin directory and its own home. Its home must be private, outside the web root and on the same filesystem as the site. The workflow uploads the tested artifact by SCP, so the server needs no GitHub token or checkout. Include .github/scripts/deploy.sh and the entire plugin source in the commit.

The remote script checks the target, verifies the checksum, prepares permissions and moves the previous olama-login directory into ~/.olama-releases/olama-login-RUN_ID-ATTEMPT/previous. It then moves the new directory into place. There is a brief gap between moves. The exit trap attempts restoration on failure during the swap. The release replaces the whole plugin directory, including any server-only files or .git checkout. Validate site health after deployment. To roll back, pause deployments and restore the previous directory under the same plugin name during maintenance. Review and prune old private release directories after the rollback window.

Deployment does not activate WordPress plugins or change saved settings. An already active plugin will run the new code immediately. The companion repositories require separate releases. Local tests covered YAML parsing, shell syntax, first install, update, checksum failure and unexpected-folder protection. GitHub-hosted execution and the actual server are unverified.

1. Review the three repository diffs independently. Review and pin external actions to vetted commit SHAs under the academy's release policy. Set branch review and a protected deployment environment. Keep credentials in environment secrets and server paths in environment variables.
2. Run the isolated browser and database suites in [the test report](TEST-REPORT.md) against release artifacts. Verify companion code is present before moving beyond observation. The Login ZIP contains only this plugin. Coordinate Users and Monitor releases separately.
3. Back up files, options, tables and existing plugin settings. Check the checksum. Extract into a new staging directory outside the public tree. Verify the expected olama-login folder and file ownership. Promote using the existing site's release process with a previous release available. Do not overwrite site configuration. Confirm plugin discovery, activate in observation and check schema, cron and site health.
4. Record approval and test evidence for each [migration phase](MIGRATION.md). Roll back on unexpected MFA cookies, account restrictions, lost gateway links, exposure of private data or poor load behavior. See [rollback](ROLLBACK.md).

## Production verification checklist

- [ ] Verify core version, PHP extensions, database privileges, application/server timestamps, HTTPS URL scheme, headers, CDN exclusions, origin access and independent backups.
- [ ] Verify existing privileged accounts, plugin integrity, administrative switches, MU files, recovery contacts, audit retention and incident response after the previous compromise.
- [ ] Inventory every legacy feature, custom role, login filter priority, direct cookie issuer, real destination and redirect rule. Check multisite or custom session handlers if applicable.
- [ ] Test disposable users of every supported type, denial and expiration via native, gateway, API and switched sessions. Confirm recovery delivery, password migration and a second synchronization.
- [ ] Validate Two-Factor enrollment, TOTP, recovery, wrong-code events, provider removal, privileged switch-back and legitimate administrator recovery.
- [ ] Rehearse active exam start/resume/autosave/submission with two browsers, concurrent family and employee sessions, and no automatic session revocation.
- [ ] Measure representative cold/warm traffic, worker queues, CPU, memory, database waits, GET, post, MFA, failures and redirects. Verify the expected pressure threshold, edge behavior and actual Redis integration.
- [ ] Verify correlation, selective Simple History events, export redaction and cron retention. Review accessibility, Arabic translations, smaller screens, browser autofill and no-JavaScript behavior.
- [ ] Exercise return to observation and restore from backup. Require separate approval before retiring any legacy extension.
