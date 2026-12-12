# Build progress (v0.1.0)

| Phase | Status |
|---|---|
| 1 Skeleton, tables, options, security helpers | done |
| 2 Gemini provider, key storage, model list, test connection | done |
| 3 Chat REST API and widget | done |
| 4 Knowledge base: posts/products, FAQ, text, URLs, files, crawl, sitemap, robots | done (PDF needs the bundled parser, see below) |
| 5 Admin screens and setup wizard | done |
| 6 Retrieval (FULLTEXT + rerank) and grounded answers | done |
| 7 Limits, spam, privacy, retention, jobs, Site Health | done |
| 8 Tests | 45 unit tests, 103 end-to-end checks on a real WordPress + MariaDB install |
| 9 Docs and ZIP | done |

Known limits: PDF text extraction needs `composer install` before `bin/build-zip.sh` (the parser is bundled and prefixed by the build); no streaming; no lead capture yet; FULLTEXT keyword retrieval (no embeddings).
