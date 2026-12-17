# Deployment and acceptance gate

## 1.2 staging

Back up both plugins, database and configuration. Test the feature branches on a staging copy using synthetic users and an independent administrator session. Check the current live baseline or move a fresh install through Observe and Preview before Live. Verify inside and outside school, including existing sessions. Keep both GitHub workflows unchanged.

## Contabo deployment

Use **Deploy Olama Login Plugin to Contabo** in GitHub Actions. It runs on pushes to main and manual dispatch. The separate **Verify and package Olama Login** workflow only tests and packages the plugin.

Configure just two Actions secrets in mossab99/olama-login, SERVER_IP and SSH_PRIVATE_KEY. No GitHub variables or deployment environment are required. The workflow follows Olama Core and connects as root on port 22. The server must already have Git access to https://github.com/mossab99/olama-login.git.

The destination is /home/olama/htdocs/olama.online/wp-content/plugins/olama-login. Back it up before deploying. A non-Git folder at that path is removed before cloning. For an existing checkout the script resets to origin/main and cleans untracked files. Server-only changes can be lost. Ownership becomes www-data:www-data. The workflow does not pin the SSH host key or create backups.

WordPress activation and settings stay unchanged. Already active plugins run updated code immediately. Coordinate the Users and Monitor changes separately and verify the site after deployment.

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
