# Integration contract · v1

## 1.2 event contract

The optional performance listener receives network_class (school, external or unknown) and start_ms with timing samples. No raw IP is added. Configuration, session changes and individual holds use INFO. Distinct account bursts and successful login after repeated failures use HIGH. Policy changes use WARNING.

Each action receives one PHP associative array. Listeners run synchronously and must not throw, send external requests or enrich the payload with form input. Request IDs are random UUIDs for one request. MFA challenge and completion are separate requests. Correlate only authorized account IDs and bounded timestamps across requests.

| Action | Fields or behavior |
|---|---|
| olama_login_attempt_started | request, exam |
| olama_login_authentication_result | The final observed authentication event at shutdown. credential_ok means password stage only. |
| olama_login_performance_metrics | Profiled events at shutdown priority 999, before the monitor's native shutdown capture. |
| olama_login_mfa_challenge | request, uid |
| olama_login_security_event | request, event, uid, actor |
| olama_login_rate_limit_triggered | request, uid |
| olama_login_session_revoked | uid, actor |
| olama_login_redirect_completed | request, scope local or other. This records a redirect decision, not receipt at the destination. |

Metrics contain kind, request, uid where known, exam, mfa_required, mfa_completed, throttled, optional reason and redirect, duration, start_ms, queries, sql_ms, cpu_ms, peak_bytes, http_count and stages. Stages are initialization, identity, credential, account, roles, session, authenticate, audit, mfa, redirect, http and monitor. Times are milliseconds except the Unix start in milliseconds. Missing measurements are null. See [measurement boundaries](PERFORMANCE.md). Event kinds include page, submission, credential_ok, failure, success, mfa_attempt, mfa_failure, mfa_challenge, recovery, logout_page, logout and security.

The Performance Monitor companion copies allowed fields, excluding user IDs, to profile.login in its existing record when capturing. Native capture settings still apply. The Security Monitor records supplemental event types prefixed ol_login_ using Olama_Security_Events::record. Its existing intelligence module handles privileged failures, successes, plugin changes and privilege changes. The companion checks provider cookie suppression before counting wp_login. Simple History receives only supplemental simple_history_log events. Verify third-party logging privacy separately.

Set the olama_login_exam_active boolean filter only from trusted server code. The default is the administrator switch. The installed Engine does not announce global exam windows. Saving an @exam rule resolves the page once using olama_exam_get_shortcode_page_url. Resave after a permalink change. No exam write, autosave, attempt or student lookup occurs on login. Exam mode suppresses decorative artwork and automated single-session eviction. Explicit safe gateway links take priority.
