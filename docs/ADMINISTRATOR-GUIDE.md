# Administrator guide

## Login & Access

Open Olama Tools → Login & Access or Settings → Login & Access. The slug remains olama-login. Use the language button for Arabic or English. Viewing requires manage_options. Changes additionally require edit_users. Investigation requires list_users and session actions require edit_user on the target.

- **Today** shows up to 1,000 recent observations within 24 hours, latest attempts and rollout. An existing live installation stays live. New installations must save Preview before Live. Going back is always possible. Enable academy login also enables fallback content rules.
- **People & devices** searches accounts, filters by role and shows effective grants, role conflicts, simulated default routes and session actions. Release account hold rotates the account counters. It cannot release an IP hold. Only other sessions can be ended in bulk for the current administrator.
- **Roles & access** assigns local destinations and one-device policies. Specific local deep links are preferred when authorized. Ordered advanced rules precede the first matching destination, then academy defaults. Use role=/path or cap:capability=/path. One-device limits pause during exam mode. Manage role definitions and feature grants in Olama Users.
- **Network access** accepts exact IPv4/IPv6 addresses and canonical CIDR network bases. List all school exit addresses including backups. Trusted proxies are separate. Only list direct peers that overwrite CF-Connecting-IP reliably. Never list an entire shared provider without verifying your routing.
- **Page permissions** lists direct restrictions and possible conditional content. Follow item links to edit restrictions. Members remains authoritative while active. Keep its data and Restrict User Access. Test guests, allowed roles and unrelated roles before retiring Members. The inventory cannot guarantee compatibility with add-ons, dynamic blocks, caches, custom APIs or direct file links.
- **Login design** offers a local logo, color contrast feedback, bilingual copy, optional telephone and WhatsApp contacts in international format, and a compact live preview. Save to open the full preview. The public form uses native WordPress authentication. Use a private browser for actual sign-in.
- **Protection** sets failed attempt thresholds and optional network pauses. School IPs keep individual account limits and network alerts. External source holds are opt-in. Retain the existing MFA provider and policy.
- **Advanced** shows timing, coverage, integrations, export and import, retention, exam mode and fallback protection. Keep configuration exports private. Configuration imports replace settings after validation.

## Network restrictions

Every role starts unrestricted. Choose school only, school during exams, custom addresses, or disabled. A user must satisfy every applicable network rule. Administrators and multisite super administrators retain a recovery path. Live policy applies to password sign-in, new cookies and subsequent WordPress user resolution. A blocked cookie is not destroyed and can work again on a permitted network. Exam restrictions follow the exam switch or the server-side exam filter. Avoid changing rules during a sitting. Cached public content and external services need separate controls.

## Emergency layout and rollback

Set `define('OLAMA_LOGIN_NATIVE', true);` in wp-config.php before WordPress loads. This restores the core appearance while keeping live account checks. Remove it to restore Olama branding. Reactivate Members before disabling the fallback or deactivating Olama Login.

## Configuration reference

| Key | Initial value and meaning |
|---|---|
| policies, destinations | Empty maps. Rules are keyed by role slug. |
| hold_minutes | 0 for fixed windows, or 5–60 minutes from threshold. |
| call, whatsapp | Empty. International numbers starting with +. |
| mode | observe. Other choices are preview and live. Only live changes login behavior. |
| profile | 1. Disable timing while keeping essential observations and security events. |
| days | 7. Range 1 through 30. |
| limit | 1. Enforced in live mode. |
| account, privileged, network | 8, 5, 150 per five-minute window. Allowed 2 through 10000. |
| proxy | Empty. Trusted direct peers or CIDR ranges. |
| school_ips, distinct, hold_source | Empty, 40, off. School network exceptions, distinct failure threshold and optional network pause. |
| mfa, roles | 0 and empty. Required sensitive accounts plus optional comma-separated role slugs when enabled. Optional provider enrollment otherwise remains honored. |
| single | Empty. Comma-separated roles whose other sessions are destroyed after successful sign-in outside exam mode. |
| exam | 0. Enable manually for scheduled tests. |
| routes | Empty. First matching role or cap:capability wins. Use one key=local-destination per line. Example cap:olama_hub_access=/wp-admin/admin.php?page=olama-dashboard for a root installation. Replace with the actual local path. Use role=@exam only with a published Engine page. |
| logout | Empty. Respect safe core destinations or site home. |
| lang, art, logo, color | ar, 1, 0 for bundled artwork, #00665f. Use a local media attachment ID to override the logo. |
| ar, en | أهلاً بكم and Welcome |
| support_ar, support_en | للمساعدة، تواصل مع إدارة الأكاديمية. and For help, contact the academy office. |

Temporary family status and expiration stay in Olama Users. No new permission grants are made.

## Portal release checklist

1. Back up the site database. Keep an administrator session open. Deploy Dashboard 1.1.0 first, then Login 1.2.0. Check both versions in Plugins. No activation cycle is needed.
2. In live academy mode sign in as a teacher with the Olama Users hub grant. Open a permitted module, return via Teacher dashboard and sign out. A teacher missing the grant goes to the public home page. No permissions are added automatically.
3. Sign in as a family and a temporary family. Verify the family portal, permitted lessons and exam links. Both family and teacher accounts should be unable to open the WordPress profile or dashboard, update their profile via REST, or request a password reset. Administrators manage passwords directly in Users. Existing passwords and assignments are unchanged.
4. Review **Login & Access → Page permissions → Preview changes**. Only unregistered teacher, assistant and family slugs with registered Olama replacements are mapped. Unregistered editor, student, supervisor, g1 through g10, kg1 and kg2 are removed. An otherwise empty rule receives administrator. Author and editor exceptions in the content provider still apply. Other unknown slugs remain for review. This operation affects page and post metadata only. It does not delete roles, edit accounts, rewrite conditional blocks or deactivate plugins.
5. Apply only after confirming the proposed access, including newly allowed audiences. The change affects Members immediately. A single non-autoloaded backup remains available under **Restore previous rules**. Restoration stops if any affected rule changed. In that case compare the backup and current rules manually before restoring from a database backup. Both tables must use InnoDB. Purge any page caches and verify guest, teacher, family and unrelated accounts before retiring Members. Keep Restrict User Access active.
6. Check the current public address in **Network access** on school Wi-Fi and outside the school. The saved network policy is independent of portal access. Leave proxy and school ranges unchanged until verified.

The portal covers WordPress screens and account controls. Public pages remain available according to their content rules. Plugins must check capabilities and nonces in their own AJAX, REST and admin-post handlers.
