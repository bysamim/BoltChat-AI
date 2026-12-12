# Decisions and deviations from the Phase 0 architecture

Decisions D1–D8 follow the recommended defaults approved on 2026-12-08:
own provider interface with a Gemini adapter; default model gemini-3.5-flash-lite with a live model list;
key via `BOLTCHAT_GEMINI_API_KEY` (encrypted option as fallback); non-streaming replies; text-layer PDFs only;
lead capture after v1; WooCommerce products indexed as public content; YITH members-only content excluded.

## Deviations (small, deliberate)

| Area | Change | Why |
|---|---|---|
| Options | Added `boltchat_advanced_settings` (log level, retention, IP hashing, delete-on-uninstall) and `boltchat_state` (install/setup state) | Keeps hot autoloaded options small |
| Schema | `sources.hits` column; extra indexes on sessions (ip_hash, created_at), conversations (created_at), feedback/usage (conversation_id); `messages.role` is varchar(20) | Analytics queries and the IP session limit; `system_note` did not fit in varchar(10) |
| Gemini defaults | temperature 1.0, max_output_tokens 2048, thinking level `low` for Gemini 3.x | Thinking tokens count against the output limit; Google recommends temperature 1.0 for Gemini 3 |
| Provider interface | One `generate()` plus `list_models()` / `test_connection()`; no streaming method yet | v1 is non-streaming |
| Cron | Custom `boltchat_minute` interval registered inside `Cron::schedule()` as well as at boot | On activation the plugin has not booted yet |
| Own host | The site's own host may resolve to loopback/private IPs (LocalWP, Docker); extra hosts get full private-IP blocking and DNS pinning | Lets the plugin crawl a local copy safely |
