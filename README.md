# Olama Login 1.2.1

Deploy **Olama Dashboard 1.1.0** before updating Olama Login. On sites already using live academy login, teacher and family accounts switch to portal-only administration immediately. Review [the release checklist](docs/ADMINISTRATOR-GUIDE.md#portal-release-checklist) first. Page rules change only when an administrator applies the migration.

Open **Olama Tools → Login & Access**. The new console includes network policies, exam restrictions, role destinations, sign-in design, session controls and a Members audit. See the [administrator guide](docs/ADMINISTRATOR-GUIDE.md) before enabling restrictions. Existing live settings remain in place.

Arabic-first and English WordPress sign-in for أكاديمية علماء المستقبل · Future Scientists Academy. The plugin adds native login branding, account orchestration, Two-Factor policy, session controls and authentication diagnostics. Initial mode is **observe**. Verify the installation with representative accounts before changing access policies.

Install the olama-login folder under WordPress plugins. Review the [audit](docs/EXISTING-AUTHENTICATION-AUDIT.md) before changing modes. The controlled live path requires the companion Olama Users changes when that plugin is installed. Performance Monitor ingestion needs its companion logger. Neither dependency is bundled. Do not retire LoginPress or LoginWP on this evidence.

Run php tests/unit.php without WordPress. All other fixtures require an isolated disposable installation. Never run them against academy data.

## Operations

- [Administrator guide and defaults](docs/ADMINISTRATOR-GUIDE.md)
- [Architecture and storage](docs/ARCHITECTURE.md)
- [Authentication flow](docs/AUTHENTICATION-FLOW.md)
- [Security and recovery](docs/SECURITY.md)
- [Integration contract](docs/INTEGRATIONS.md)
- [Benchmark results](docs/PERFORMANCE.md)
- [Test report and compatibility matrix](docs/TEST-REPORT.md)
- [Migration](docs/MIGRATION.md), [rollback](docs/ROLLBACK.md) and [deployment checklist](docs/DEPLOYMENT.md)

The academy logo is from the local WordPress media library. Retain academy branding only where authorized. Telescope artwork and local IBM Plex Sans Arabic subsets are from the supplied design. See assets/OFL.txt. No external font or script is required by this plugin.
