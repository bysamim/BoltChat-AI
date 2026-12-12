# Background jobs

Jobs (crawl, index_source, sync, cleanup) live in the `boltchat_jobs` table and run in 20-second slices from WP-Cron:

* `boltchat_run_jobs` every minute (custom `boltchat_minute` interval)
* `boltchat_daily` (retention cleanup, log trimming)
* `boltchat_sync` (daily/weekly re-index, or off)

Real cron (recommended on LocalWP, low-traffic sites, or with `DISABLE_WP_CRON`):

    * * * * * curl -s https://example.com/wp-cron.php?doing_wp_cron >/dev/null
    # or
    * * * * * cd /path/to/site && wp boltchat run_jobs

WP-CLI: `wp boltchat run_jobs | crawl [--mode=posts|sitemap|homepage] | status | migrate`.
Admins can also press "Run now" on Knowledge > Jobs.
