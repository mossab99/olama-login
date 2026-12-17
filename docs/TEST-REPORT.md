# Test report

## 1.2.0-beta.1 release checks

Tested using PHP 8.4.12 with an isolated loopback WordPress and MySQL fixture. Login suites passed 16 unit, 39 protection, 44 integration and 57 academy assertions, one eight-worker concurrency scenario and one listener handoff test. Monitor passed 101 isolated integration checks plus its timing summary test. The disposable monitor test copy used the isolated MySQL port and a dedicated test database name.

Chrome verified the login flow layout, RTL, keyboard focus and recovery screens. Console tests submitted settings, checked mode preservation, verified shortcut, normal and import stage guards, restored exported configuration, and rendered every tab at 1280, 768, 390 and 320 px in both languages. Tests use synthetic identities. Run tests/console.cjs only with an isolated live fixture, OLAMA_LAB set to its loopback URL and the disposable WordPress root as argument. It resets the synthetic lab administrator credential. Browser dependencies are Playwright Core and Chrome.

Not verified for this release: production data and traffic, real carrier or CDN proxy arrangements, provider MFA challenges, real email delivery, every Members extension, manual screen reader behavior and real-device zoom. Earlier test records below belong to previous releases.

## Earlier runs

All tests ran against synthetic fixtures on a separate loopback database or stand-alone stubs. The original WordPress database, files under core, active site plugins and academy accounts were not test targets.

## Executed

- [44 PHP checks](../tests/checks.txt) passed, covering password and email authentication, API application passwords, account rejection, temporary aliases, prior policy errors, recovery key consumption, a second provision after reset, routing, throttling, proxy handling, MFA provider outage, native sessions, logout and export exclusion checks.
- Existing Users temporary authentication and member tests and Gateway late styles, exam return and signed-link tests passed. The Users test now distinguishes no previous handler result from a denial.
- Chrome passed login width, language direction and keyboard progression tests in both languages at 1280, 768, 390 and 320 pixels. Invalid credentials and recovery views were captured. Representative desktop, tablet, narrow, error, recovery and challenge images were inspected. The test server lacked a normal theme and some unrelated favicon requests returned 500. No such result was used as login evidence.
- Official Two-Factor 0.17.0 backup-code challenge withheld the logged-in cookie. A valid code yielded an authenticated dashboard. An invalid code produced no cookie and a recorded failure. All five admin sections loaded with and without the monitor navigation. Verified a missing nonce returned 403 and both actual JSON downloads had the correct event visibility.
- Performance Monitor recorded profile.login.kind, Security Monitor logged a single successful privileged event for a completed flow, and Simple History 5.38.0 stored a supplemental session-revocation test event. Known and unknown password recovery redirected identically with outbound mail intercepted. Native keys were exercised separately.
- [Benchmarks and scope](PERFORMANCE.md) include CPU, SQL counts, memory, monitoring comparison and concurrency. PHP syntax checks and companion diff whitespace checks passed.

## Reproduction

1. Create an isolated WordPress test root named wp with a brand-new empty database named olama_fixture. Set OLAMA_DISPOSABLE to boolean true only there. Use a disposable host, disable external HTTP, intercept mail with pre_wp_mail and bind test services only to loopback. Do not copy business configuration, salts, plugins with production credentials, users or uploads.
2. Install core and the original Users plugin. Run php tests/bench.php PATH_TO_FIXTURE_WP 20 for the before series. Install the Users companion and this plugin. In this isolated fixture only set mode to live, account threshold to 100 and MFA off. Repeat the command. The script creates or resets its synthetic users, including boss, and injects a denial at 23.
3. With no provider active run php tests/integration.php PATH_TO_FIXTURE_WP. Run node tests/burst.cjs PATH_TO_FIXTURE_WP for the CLI sign-on workloads. These change disposable settings. Run timing tests on fresh snapshots to avoid bucket carryover.
4. Install playwright-core and Chrome on the test machine. Copy the browser scripts into the parent directory of wp, serve wp on a loopback port, set OLAMA_LAB to its local HTTP origin and run node visual.cjs. Install Two-Factor and run node mfa.cjs there. With Olama Tools present set OLAMA_TOOLS=1. For the negative test set OLAMA_INVALID_CODE=1 and run it last. Fixtures exchange randomly generated test secrets only through process pipes.
5. Tear down the isolated services and destroy fixture data after review. No load tool should be pointed at production.

## Compatibility matrix

| Dependency | Evidence | Still needed |
|---|---|---|
| WordPress 7.1.4, PHP 8.4.12 | Native login, sessions, recovery API and exports exercised | Confirm production versions, TLS and email |
| Olama Users 0.8.0 plus companion | Synthetic family, personal credential sync, employee and temporary tests | Production identity collisions, default role mappings and contact policy |
| Two-Factor 0.17.0 | Recovery-code pass/fail, cookie boundary and outage | TOTP, email, exhausting backup codes, provider upgrades and assisted recovery |
| Monitor 2.1.1 plus companion | Recorded metrics and privileged event | Retention, dashboards and incident correlation under load |
| Simple History 5.38.0 | Supplemental event in isolated download | Actual site settings and independent log redaction |
| Members and User Switching | Loaded during MFA sign-in | Switch, return, rescue and custom capabilities |
| Gateway | Existing signed-return tests and plugin loaded | End-to-end family gateway, real exam resume and submissions |
| Engine, School, Core, Management, Employees, Oracle Sync, Transportation | Relevant local source inspected | Integrated business fixtures and active exams |
| LoginPress, LoginWP, Restrict User Access, Family Billing | Absent locally | Full inventory, rule comparison and retirement decision |
| Cloudflare, Redis, NGINX | No production access | Cache, origin, proxy and capacity tests |

Also verify keyboard-only and screen-reader use throughout recovery, reset and MFA, no-JS login, mobile keyboards, loading states, protected switch-back, plugin deactivation and the staging rollback drill. No full accessibility or production security certification is implied.

## Captures and additional checks

Eight standalone unit assertions passed. Run php tests/unit.php without loading WordPress. The browser test also checked missing-nonce denial, one-hour exports and the invalid backup-code branch. The wider stack included the downloaded Simple History test plugin. The mail interceptor prevented test delivery.

[Arabic desktop](screenshots/ar1280.png) · [English desktop](screenshots/en1280.png) · [Arabic narrow](screenshots/ar320.png) · [English mobile](screenshots/en390.png) · [Tablet](screenshots/en768.png) · [Recovery](screenshots/arreset.png) · [Error](screenshots/enerror.png) · [MFA](screenshots/challenge.png)

A final isolated deactivation smoke test confirmed the cleanup job was unscheduled, a personal family password remained valid, a wrong password failed, and suspended metadata blocked login with the companion Users code. Full staging rollback and provider-policy continuity still need independent verification.
