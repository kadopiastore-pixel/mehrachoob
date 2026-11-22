# Project: Mehra Wood (mehrachoob.com now → mehrachoob.ir later) — WooCommerce + woodshop-core

Persian (RTL) online store for wooden products. Retail (B2C) first, wholesale (B2B) later.

## Docs
- Spec: `docs/PRD.md`. Always reference FR/AC IDs in commits and PRs.
- Build order = phases in PRD §0.1 and milestones in §8, NOT section order. Current phase: **P1 (B2C launch, mirror category only)**.
- Open questions: `docs/OPEN-QUESTIONS.md`. Category tree, slugs, codes and attributes: `docs/CATEGORIES.md`.
- Before starting a milestone, check its open questions; use the stated default only if the owner accepted it.
- Talk to the owner in Persian. Code, identifiers, commits in English.

## Layout
- `wp-content/plugins/woodshop-core/` — ALL custom business logic. PSR-4 `Woodshop\Core\` → `src/`.
- `wp-content/themes/woodshop-child/` — visual changes only (CSS, small template tweaks). No business logic.
- `bin/` — WP-CLI setup and sync scripts (run through Docker, see README).
- `config/theme-mods.json`, `content/pages/*.txt`, `content/blocks/*.txt` — versioned Flatsome settings and UX Builder content.
- `private/` (gitignored) — licensed files such as `flatsome.zip`. Never commit them.

## Rules
- Never edit WP core, WooCommerce, or the Flatsome parent theme.
- After any change made in the WP admin UI (Customizer, UX Builder), run `bin/export-theme-mods.sh` / `bin/export-content.sh` and commit.
- PHP 8.2, prefix `ws_` for functions/hooks/options, tables `{$wpdb->prefix}ws_`, text domain `woodshop-core`.
- HPOS only: use `wc_get_order()` / `wc_get_orders()`; never query `wp_posts` for orders.
- Money is integer toman. Never use floats for prices.
- Pricing, inventory and tier logic must be deterministic and unit-tested. LLM output never sets prices or any number without human approval.
- B2B features stay behind the `ws_b2b_enabled` option (off until P6). Wholesale prices (`price_t1..t3`) must never appear in HTML, page cache, REST/Store API, feeds or schema.
- Long operations go through Action Scheduler in batches of 100.
- UI strings in Persian via `__()`; Jalali dates and Persian digits in UI; Latin digits in data.
- Secrets (SMS key, LLM key, Bale bot token) only as constants in `wp-config` / `.env`, never in the DB or git.
- Data sources are the owner's call (1405/08): import product data (names, photos, specs, stock) from any source the owner names, e.g. mano-store.com for mirrors. Do not pull from other stores on your own initiative. Imported products stay drafts until the owner approves prices (pricing rule below).

## Commands
This machine has NO Docker. The active local stack is portable (tools/ + .local/, both gitignored):
- `bash bin/local.sh start|stop|status|setup` · WP-CLI: `bash bin/local.sh wp <command>` · tests: `bash bin/local.sh test`
- Site: http://127.0.0.1:8080 (server binds 127.0.0.1, not ::1). DB: MariaDB on 127.0.0.1:3307. Credentials in `.env`.
- When running the web server from an automated shell, start it as a background task (`tools/php/php.exe -S 127.0.0.1:8080 -t .local/wordpress bin/router.php`); a nohup'd process dies when the tool shell exits.
- curl needs `--noproxy '*'` for localhost (an HTTP proxy is set in the environment).
- The repo path has spaces: php.exe needs Windows paths (`cygpath -w`), and WP-CLI's self-launched subcommands (e.g. the flush inside `wp rewrite structure`) fail; run those steps explicitly.
- Docker alternative (servers / other machines): `docker compose up -d`, `bash bin/setup.sh`, `docker compose --profile cli run --rm wpcli wp <command>`.
- Before finishing a task: in `wp-content/plugins/woodshop-core` run phpcs (`../../../tools/php/php.exe vendor/bin/phpcs`) and phpunit (`bash bin/local.sh test`).
