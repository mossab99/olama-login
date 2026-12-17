# Staged migration

**A. Observe.** Take a verified backup. Preserve both legacy plugins and configuration. Establish actual versions, active plugins, overrides, existing sessions, login URLs, legacy CSS, redirects, CAPTCHA, mail and MFA rules. Install Login alone in observe mode. Record a normal day and a representative peak. Review access logs for sensitive query parameters. Separately review and stage the companion changes. The Users patch affects password ownership and legacy retries independently of Login mode.

**B. Preview.** Switch to preview. Review Experience as an authorized administrator. Test Arabic and English, compare preview_route in restricted exports and record expected outcomes by role. Rehearse a restore. Verify all protected users can enroll and recover before considering enforcement.

**C. Controlled activation.** Apply the reviewed companion releases, verify the provider and use a staging clone with synthetic data. Test live mode with the full stack, then an approved maintenance window with existing administrator sessions open. Live mode is site-wide. Keep single-session restrictions off. Validate privileged MFA in a new browser before closing prior sessions. Enable enforcement only after the checklist passes. Observe multiple peaks and exam windows.

**D. Retirement.** No retirement is recommended yet. Compare LoginPress and LoginWP rules and all unavailable dependencies first. When independently approved, retire one component at a time with rollback checkpoints. Keep legacy data. Stop at any failed legitimate login, unexpected cookie, lost deep link or material latency regression.
