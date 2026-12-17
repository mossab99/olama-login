# Olama Login 1.1.0-beta.4

Live login accepts Arabic and Persian family digits. Under **Access & Security → School network**, enter school internet exit addresses before enabling optional network holds. The default is to alert after 40 distinct failed accounts per IP in a fixed five-minute window. See the [administrator guide](docs/ADMINISTRATOR-GUIDE.md) for emergency recovery and shared-network behavior.

For the prototype, open **Olama Tools → Olama Login → Overview**, review the detected roles and destinations, check the confirmation and select **Enable academy login**. See the [administrator guide](docs/ADMINISTRATOR-GUIDE.md) for compatibility checks and rollback.

Arabic-first and English WordPress sign-in for أكاديمية علماء المستقبل · Future Scientists Academy. The plugin adds native login branding, account orchestration, Two-Factor policy, session controls and authentication diagnostics. Initial mode is **observe**. This is a staging candidate. Production acceptance is outstanding.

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

The academy logo is from the local WordPress media library. Retain academy branding only where authorized. The telescope SVG is original. No external font or script is required by this plugin.
