# Architecture

Olama Login 1.0.0 uses the Olama\\Login PHP namespace and boots at plugins_loaded 90. The entry point owns versioned schema 1, defaults and hourly cleanup. Access owns the live authentication pipeline, routing, provider policy, source validation and counters. Telemetry records request outcomes and broadcasts hooks. Experience loads in preview/live and styles core login screens. Admin and Reports load only under WordPress administration. All identities, password hashes, authorization and session storage stay with WordPress and Olama Users.

The optional companion changes are listed in [the audit](EXISTING-AUTHENTICATION-AUDIT.md). Without Users, ordinary WordPress accounts work. A marked business account whose status cannot be confirmed is denied. An installed older Users release must be updated before live mode. No global plugin suppression, Oracle synchronization, credential cache, private session issuer, custom hashing or external HTTP client is introduced.

## Storage

The site prefix precedes ol_login_events and ol_login_limits. The first stores timestamp, kind, numeric account reference when known, duration and structured JSON, indexed by time, subject/kind/time and kind/time. This gives diagnostics when the external recorder is disabled. The other is an atomic counter store with a keyed digest primary key and expiry index. WordPress transients alone cannot guarantee atomic increments across workers. JSON comes only from controlled fields. No submitted identifier is stored in those tables.

Estimate about 1 KB per measured request plus indexes, varying with data. At 10,000 events/day and seven days plan for roughly 70 MB plus indexes and safety margin. Each distinct failing account/source pair adds at most three active counter keys per purpose per window. Hourly cleanup deletes at most twelve batches of 500 rows per table. Configure reliable cron and alert on backlog. Expired buckets are logically inaccessible even before deletion. A sustained flood needs edge controls and more frequent cleanup.

Deactivation unschedules cleanup but preserves data. Re-activation retains saved settings, including live mode. Uninstall keeps evidence by default. Only a deliberate OLAMA_LOGIN_PURGE boolean true in wp-config during uninstall drops these two tables and owned options. Personal password ownership remains in Users. Network-wide multisite activation and replacement session stores require separate validation.
