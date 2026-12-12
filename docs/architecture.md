# Architecture

The full Phase 0 architecture is the Claude Doc linked in the project. Code map:

* `src/Core` boot, container, activation, cron, CLI, system status
* `src/Settings` options and sanitising
* `src/Database` schema and migrations (9 tables)
* `src/Security` crypto, redaction, tokens, ULIDs, URL policy, safe HTTP client
* `src/AI` provider interface, Gemini adapter, key store, pricing
* `src/Knowledge` cleaning, chunking, indexing, crawling, retrieval
* `src/Chat` sessions, conversations, prompt building, answer parsing, orchestration
* `src/Access` rate limits and spam checks
* `src/REST` public and admin controllers
* `src/Admin`, `templates/admin`, `assets/admin` admin screens
* `src/Frontend`, `assets/widget` the visitor widget
* `src/Privacy`, `src/Health`, `src/Analytics`, `src/Integrations`
