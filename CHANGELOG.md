# Changelog

## 1.2.2

- Check account eligibility before User Switching clears the original session. Explain blocked switches to the authorized operator.
- Open the corresponding academy portal directly and show the native switch-back link in teacher navigation.

## 1.2.1

- Refresh Arabic and English login, recovery and saved preview screens using the system font, local telescope artwork and configurable captions.
- Add input-driven constellations, reduced motion, compact mobile layouts and a single-column exam layout.
- Put academy help beside Remember me and keep password recovery available to eligible accounts. Restore the submit button after interrupted navigation.

## 1.2.0 · 2026-12-18

- Restrict teachers and families to their portals in live academy mode. Block self-service profile updates and password resets, including previously issued links.
- Use Olama Dashboard 1.1.0 for teacher module navigation and permission checks.
- Add a page restriction preview and reversible migration for retired role names. Preserve existing role assignments.
- Show whether the current network address matches saved school ranges.

## 1.2.0-beta.1

Bilingual console, native telescope sign-in, trusted CIDR ranges, optional timed holds, role-based network controls, Members review and sampled performance cohorts. Existing MFA remains unchanged.

## 1.1.0-beta.4

- Normalize digit-only family identifiers for login, throttling and recovery. Preserve the submitted username on failed sign-in.
- Detect distinct failed accounts per source, exempt school networks from network penalties and offer optional source holds.
- Display bilingual countdowns for public holds. Keep sensitive account thresholds private.
- Count all protected accounts before pagination and support the emergency native layout flag.

## 1.1.0-beta.3

- Send families to the family portal and authorized staff to the Olama Dashboard even when the login form requests the homepage. Preserve specific deep links and custom rules.

## 1.1.0-beta.2 · 2026-12-17

- Enable the branded WordPress login and Teacher and Family routes in one action.
- Add a fallback for Members content rules, role restrictions, selected blocks and shortcodes, and private site, feed and REST settings.
- List restricted content under Access & Security and link role management to Olama Users.

## 1.0.0 · 2026-12-17

- Added observation, administrator preview and controlled live modes.
- Added native Arabic and English sign-in, reset styling, language selection and a shortcode route.
- Added guarded Users integration, trusted proxy handling, failure counters, Two-Factor policy, session controls and ordered redirects.
- Added timing and security events, administrator summaries, JSON exports, retention and packaging.
- Documented isolated evidence, companion requirements and remaining release checks.
