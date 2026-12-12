# BoltChat-AI

BoltChat AI is a WordPress plugin that adds an AI website assistant to your site. It answers visitors from your own pages, posts, WooCommerce products, FAQs and files, using your own Google Gemini API key, and links to the pages each answer came from. When the answer is not on your site, it says so instead of guessing.

Current version: **0.1.3** (requires WordPress 6.5+ and PHP 8.1+).

## Install

1. Build the ZIP (see below), or use a released `boltchat-ai-<version>.zip`.
2. In WordPress, go to Plugins > Add New > Upload Plugin, upload the ZIP and activate it.
3. Add your Gemini key to `wp-config.php` (recommended):
   ```php
   define( 'BOLTCHAT_GEMINI_API_KEY', 'your-key-here' );
   ```
   Or paste it in BoltChat AI > Providers, where it is stored encrypted.
4. Follow the setup wizard: test the connection, choose what to learn from, try the test chat, then switch the chat on for visitors.

## Build

```bash
composer install          # dev tools and the PDF parser
bash bin/build-zip.sh     # writes build/boltchat-ai-<version>.zip
```

The build bundles the PDF parser under the plugin's own namespace, minifies widget assets when `npx terser`/`csso` are available, and leaves out everything listed in `.distignore`.

## Develop and test

```bash
composer install
vendor/bin/phpunit        # unit tests
vendor/bin/phpcs          # WordPress coding standards
vendor/bin/phpstan        # static analysis
```

CI runs the same checks on every push (`.github/workflows/ci.yml`).

## Layout

- `boltchat-ai.php`: plugin bootstrap
- `src/`: plugin code (AI provider, chat, knowledge index, REST, admin, privacy, security, jobs)
- `assets/`: admin and widget JS/CSS
- `templates/`: admin views
- `config/`: defaults, capabilities, exclusions, model pricing
- `tests/`: unit and integration tests
- `docs/`: architecture, security, privacy, cron, developer hooks and decision notes
- `readme.txt`: WordPress.org plugin readme

## Security

Never commit API keys. Keep the Gemini key in `wp-config.php` or the encrypted settings field. See `docs/security.md`.

## License

GPLv2 or later.
