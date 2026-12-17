# Administrator guide

## Academy prototype

On a test copy, back up the database, keep an administrator session open and review the detected roles on Overview. Confirm the checkbox and click **Enable academy login** once. This selects live mode, academy redirects and Members fallback together. It leaves other plugins active and preserves existing MFA settings.

Test with LoginPress and LoginWP inactive on the copy. Check sign-in, lost password, reset and logout in a separate browser. Teachers with `olama_hub_access` should reach the Olama Dashboard and families should reach `/family/`. Both default to the home page after logout. Explicit local destinations and configured login rules can take priority. Confirm both pages actually open with the intended permissions.

Members retains control while active. With Members inactive, inspect **Access & Security** and compare restricted pages as a guest, allowed user and unrelated user. Test blocks, shortcodes, feeds, REST responses and any cached pages. The fallback reads existing Members options and role metadata. Keep that data. Use Olama Users for role and capability management. Direct file URLs, custom endpoints, other plugins' access rules and every Members add-on are outside this prototype's coverage. Keep Restrict User Access and any required MFA provider in place.

For rollback, reactivate Members before disabling the fallback or Olama Login. Restore any extra privacy restrictions in Members first. Returning to observe mode leaves the fallback enabled independently. Restore LoginPress and LoginWP and verify sign-in again.

Open Olama Tools → Olama Login, or Settings → Olama Login if the hub is unavailable. Viewing requires manage_options. Changes additionally require edit_users. Investigation requires list_users and revocation requires edit_user for the subject. All administrative forms use nonces. The five sections are English. The public experience defaults to Arabic and supports English.

- **Overview** shows the most recent 1,000 observations in 24 hours, including missing coverage, confirmed successes, failures, rates, holds, p95 and overlap. No successes means verification is needed. Inspect both security events and latency before changing policy.
- **Experience** controls the logo, copy, contrast, art and ordered routes. Preview is a disabled administrator form. Validate the real provider interface on staging. [olama_login] on a singular page sends signed-out visitors to the native branded flow and shows logout when signed in. Use the standard WordPress lost-password URL. Add ol_native=1 to wp-login.php for the core layout under the same access checks.
- **Access & Security** lists protected candidates in pages of 100 site users. Review all pages and each session before revoking. The selected role list adds to built-in sensitive capabilities. Keep a second trusted administrator enrolled. Confirm revocations deliberately during an exam.
- **Performance** shows measured stages, hourly latency, CPU, memory, queries and exam subsets. A missing SQL timer is normal with query logging disabled.
- **Settings** controls migration and retention. Download redacted summaries for technical review. Restricted exports include event-level account IDs. Keep configuration exports private because they contain routes and trusted proxies. Review every field before importing a complete configuration. Diagnostics support 1h, 24h, 7d, 30d and inclusive local custom dates. Event pages contain at most 1,000 rows. Read coverage.more and increment the event page. User pagination is independent. Results can shift as new rows arrive. Retention bounds available history.

## Configuration reference

| Key | Initial value and meaning |
|---|---|
| mode | observe. Other choices are preview and live. Only live changes login behavior. |
| profile | 1. Disable timing while keeping essential observations and security events. |
| days | 7. Range 1 through 30. |
| limit | 1. Enforced in live mode. |
| account, privileged, network | 8, 5, 150 per five-minute window. Allowed 2 through 10000. |
| proxy | Empty. Exact comma-separated direct peer addresses only. |
| mfa, roles | 0 and empty. Required sensitive accounts plus optional comma-separated role slugs when enabled. Optional provider enrollment otherwise remains honored. |
| single | Empty. Comma-separated roles whose other sessions are destroyed after successful sign-in outside exam mode. |
| exam | 0. Enable manually for scheduled tests. |
| routes | Empty. First matching role or cap:capability wins. Use one key=local-destination per line. Example cap:olama_hub_access=/wp-admin/admin.php?page=olama-dashboard for a root installation. Replace with the actual local path. Use role=@exam only with a published Engine page. |
| logout | Empty. Respect safe core destinations or site home. |
| lang, art, logo, color | ar, 1, 0 for bundled artwork, #00665f. Use a local media attachment ID to override the logo. |
| ar, en | أهلاً بكم and Welcome |
| support_ar, support_en | للمساعدة، تواصل مع إدارة الأكاديمية. and For help, contact the academy office. |

Temporary family status and expiration stay in Olama Users. No new permission grants are made.
