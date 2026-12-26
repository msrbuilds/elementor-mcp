# AGENTS.md

Entry point for every coding agent in this repository (Claude Code, Codex, Cursor, Copilot and others). `CLAUDE.md` only imports this file.

EMCP Tools is a WordPress plugin that exposes WordPress, page builders and popular plugins as MCP tools through the MCP Adapter (server `/wp-json/mcp/emcp-tools-server`, ability names `emcp-tools/*`). Needs WordPress 6.9+ and PHP 8.1+; Elementor is optional. The current version is `EMCP_TOOLS_VERSION` in `emcp-tools.php`.

## How to use this file

- This file is loaded into every session, so it holds only the rules, the traps that fail silently, and an index.
- **Before you change an area, read its topic file from the index below.** Those files hold the design decisions and the traps that cost time. Read only the ones the task touches; for a symbol or option name, search `docs/agents/` first.
- **Adding knowledge:** put it in the matching topic file, never here. A new topic gets a new file plus one index row. Add a line here only when it applies to every task, and keep this file under 20 KB. Never link a topic file with an `@` import: that loads it into every session again.
- Notes in topic files are dated. Labels such as "local" or "unreleased" describe the day they were written; check `CHANGELOG.md` and git tags for what shipped.

## Working rules

Full wording and background: [docs/agents/working-rules.md](docs/agents/working-rules.md).

- **Copy style:** never use em dashes in any copy (changelog, readme, docs, commits, social posts, replies). Use a colon, comma or full stop.
- **Release discipline:** build locally and stop. Never push, tag, create a GitHub release, upload to Freemius or deploy until the user says "push" or "release". Commit when asked.
- **Design:** flat colours only, no gradients, no generic AI-looking layouts.
- **Live-verify integrations:** install the real plugin or theme and verify its API with `wp eval-file` before writing an integration; ship a live smoke beside the stubbed unit test.
- **Integration specs and plans:** walk every write, undo and recovery path through the 13 points in [docs/agents/integration-specs.md](docs/agents/integration-specs.md) before review.
- **Two repos:** public `msrbuilds/elementor-mcp` and the private Pro overlay, the `pro/` submodule. Commit `pro/` first, then the main repo with the new gitlink. A file belongs in `pro/` only if every consumer is Pro.
- **EMCP Lite** is a separate codebase at `F:/laragon/www/emcp-lite/wp-content/plugins/emcp-lite`. Never activate both editions to combine features. Read [docs/agents/lite.md](docs/agents/lite.md) before touching it or porting to it.
- **Private docs:** handoffs, plans, specs and reviews go in `docs/`, which is git-ignored except for the public guides and `docs/agents/`. `docs/agents/` is tracked and public: no secrets, customer details or unpublished vulnerabilities there. Never add an internal doc at the repo root.
- **Tool catalog:** after any change to a tool, operation, tier, default state or requirement, run `npm run build:tool-catalog` in `F:\Projects\MSR Builds\Products\EMCP\website` and commit `src/data/tool-catalog.json` there. The change must be active on msrplugins.test.
- **Release gate:** before zips or a release, install the exact Free, Pro and Lite builds on fresh sites running the newest WordPress; check activation, admin screens, a real MCP call and a Gateway call. Then set "Tested up to" to that version. A green unit suite is not enough.
- **Version gates are floors, never ceilings** for builders and block packs. Plugin integrations with History keep their qualified gates; some accept later releases of the same major. See the full rule before adding or changing a gate.
- **Long-lived MCP processes hold stale code:** after changing plugin PHP, tell the user to reconnect their stdio MCP server instead of debugging a phantom.
- **Waiting:** poll for the condition with a time limit and a failure exit, never a long fixed `sleep`; run waits over a minute in the background.
- **Destructive tests** run on disposable sites, never on the local dev sites.

## Commands

- `phpunit`: Pro suite (`pro/tests`). `phpunit -c tests/phpunit.xml`: public suite. In a git worktree set `EMCP_WP_ROOT` if about 40 block tests fail.
- `php tests/support/run-parallel.php all`: both suites at once in several processes, about 9 seconds. Use it for full runs; name a config (`tests/phpunit.xml`) for one suite.
- `npm run build` (commit its output), `npm test` (Jest), `npm run test:e2e` (Playwright, setup in [docs/agents/admin-ui.md](docs/agents/admin-ui.md)).
- `php tests/support/build-class-map.php`: regenerate the class maps; `--check` only verifies them.
- Release build: `bash pro/tools/build-release.sh` from a clean tree, then `verify-release-zip.sh` on both zips. It overwrites the zips of the current version. Policy and steps: [docs/agents/release.md](docs/agents/release.md).
- Freemius gets the premium zip only, and its auto-generated free build stays unreleased. Free ships through GitHub releases, which must carry `emcp-tools-<version>.zip` and never the Pro zip.

## Traps that fail silently

- **New ability class:** add it to the class map in `pro/tests/bootstrap.php`, or `register_groups()` aborts and later groups vanish. Pass `'category' => 'emcp-tools'`, or WordPress drops the ability.
- **New runtime file or class:** add it to `EMCP_Tools_Bootstrap::RUNTIME_FILES` or the Pro loader's `FILES`, then regenerate the class maps. Admin REST and data classes go in `BACKEND_FILES`. Runtime files only declare classes, with no hooks or functions. See [docs/agents/boot.md](docs/agents/boot.md).
- **New Pro file:** `pro-manifest.txt` and the Pro loader's lists are separate; it needs both. In the loader, `FILES` is runtime and `MCP_FILES` is skipped on front-end views.
- **Licence check:** the accessor is `emcp_tools_fs()`. `emcp_pro_fs()` does not exist, and code guarded by it fails without an error.
- **New tool:** needs an admin catalog entry (`get_all_tools()`), and writes ship off through a new `DEFAULTS_VERSION` step. `input_schema` is a flat object (no top-level `anyOf`) and every property needs a `type`.
- **Malware scanners quarantine this plugin:** never write webshell signatures intact, and never put a base64 decode next to a file write or an unserialize, in code, comments or tests. See [docs/agents/security.md](docs/agents/security.md).
- **REST routes with several endpoints** need a `permission_callback` on each endpoint; a top-level one is ignored and the route is open.
- **A tool that reads or writes a second object** through another argument must check access to it itself; the shared wrapper checks only `post_id` and `term_id`.
- **A new tool that writes `post_content`** must refuse Enfold builder pages (`EMCP_Tools_Content_Abilities::enfold_page()`).
- **Elementor saves** go through `EMCP_Tools_Data::save_page_data()` / `save_page_settings()`, never raw meta. `wp_slash()` data before `update_post_meta()` or `wp_update_post()`.
- **A new place that stores a secret** must be added to `EMCP_Tools_Secret_Reseal`.
- **Options in long-lived processes:** clear the option cache before a read-modify-write, and test races and undo with two processes; one process hides the bug.
- **MySQL reports changed rows, not matched rows:** an identical UPDATE returns 0.
- **Shell heredocs and scripted edits** turn escapes such as `"\n"` into raw characters: check the file afterwards.
- **Never pair `git stash` with `git stash pop`** to test a clean tree: with only `pro/` dirty nothing is stashed, and the pop applies an old unrelated stash.

WordPress coding standards apply: sanitize input, escape output, prepare SQL, check nonces and capabilities, make strings translatable, prefix everything.

## Topic index

All files are in `docs/agents/`.

### Core

| Working on | Read |
|---|---|
| Folder map, hooks, core layers, permissions, conventions, companion projects | [architecture.md](docs/agents/architecture.md) |
| Boot order, class maps, visitor requests, cron in page views | [boot.md](docs/agents/boot.md) |
| `EMCP_Tools_Plugin`, MCP Adapter, missing tools, pass-through, compact mode, agent skills, MCP log | [mcp-server.md](docs/agents/mcp-server.md) |
| Client configs, `bin/mcp-proxy.mjs`, connection troubleshooting | [mcp-clients.md](docs/agents/mcp-clients.md) |
| `EMCP_Tools_OAuth_*`, `/.well-known/` discovery | [oauth.md](docs/agents/oauth.md) |
| `includes/cloud/`, Gateway credential, keepalive, onboarding, managed config | [cloud.md](docs/agents/cloud.md) |
| Safe Updates runtime (`EMCP_Update_Runtime`), snapshots, restore | [safe-updates.md](docs/agents/safe-updates.md) |
| `admin-src/`, `pro/admin-src/`, `EMCP_Tools_Admin_*`, `@emcp/ui`, dashboard, sale strip | [admin-ui.md](docs/agents/admin-ui.md) |
| AI Chat engine, screen, editor panels | [ai-chat.md](docs/agents/ai-chat.md) |
| `includes/modules/`, Image Optimization | [modules.md](docs/agents/modules.md) |
| Zips, Freemius, updater, free/pro split, Free and Pro both active | [release.md](docs/agents/release.md) |
| What shipped when, old reviews, the 3.17.1 fixes | [release-history.md](docs/agents/release-history.md) |
| `class-content-abilities.php` (posts, terms, meta) | meta guard in [security.md](docs/agents/security.md), date and status rules in [backup-migrate.md](docs/agents/backup-migrate.md) (ticket 206), tools in [tools-reference.md](docs/agents/tools-reference.md) |
| Tool tables, taxonomy term tools, historic counts | [tools-reference.md](docs/agents/tools-reference.md) |

### Data and safety

| Working on | Read |
|---|---|
| `EMCP_Tools_Change_Log`, undo, History screen | [history-ledger.md](docs/agents/history-ledger.md) |
| Secrets, protected meta, private folders, advisories, management access | [security.md](docs/agents/security.md) |
| Analyzer, scanner, access log, processes, hardening, file tools, quarantine | [security-tools.md](docs/agents/security-tools.md) |
| `query`, row tools, `get-option` / `patch-option`, SQL lexer | [database.md](docs/agents/database.md) |
| `find-text`, `replace-text`, `search-replace` | [find-replace.md](docs/agents/find-replace.md) |
| `includes/redirects/`, `find-broken-links` | [redirects.md](docs/agents/redirects.md) |
| `pro/includes/migrate/`, connector, pushes, scheduled backups | [backup-migrate.md](docs/agents/backup-migrate.md) |
| `includes/static-site/` | [static-site.md](docs/agents/static-site.md) |
| Custom widgets and blocks, PHP snippets, Widget Builder data, plugin export, project memory | [sandbox.md](docs/agents/sandbox.md) |

### Builders and themes

| Working on | Read |
|---|---|
| Elementor data, stylesheets, revisions, atomic elements, global classes | [elementor.md](docs/agents/elementor.md) |
| Essential Addons, Premium Addons, UAE | [elementor-addons.md](docs/agents/elementor-addons.md) |
| `includes/themer/`, loops, dynamic data, PHP templates | [themer.md](docs/agents/themer.md) |
| Bricks, Templates library (`EMCP_Tools_Pro_Templates`) | [bricks-templates.md](docs/agents/bricks-templates.md) |
| Otter, Visual Composer, Blocksy, Beaver Builder | [page-builders.md](docs/agents/page-builders.md) |
| Enfold | [enfold.md](docs/agents/enfold.md) |
| Flatsome, and the 3.21.3 review | [flatsome.md](docs/agents/flatsome.md) |
| Uncode, WPBakery | [uncode.md](docs/agents/uncode.md) |
| BeTheme | [betheme.md](docs/agents/betheme.md) |
| Active theme, GeneratePress, Astra, Kadence, Spectra, WP-CLI tools, SVG uploads | [themes.md](docs/agents/themes.md) |

Avada, Breakdance, Divi, Oxygen, Thrive, Kirki and GSAP have their own guides at `docs/<NAME>-INTEGRATION.md`; so do several builders above.

### Plugin integrations

| Working on | Read |
|---|---|
| Crocoblock: JetEngine, filters, popups, booking, reviews | [crocoblock.md](docs/agents/crocoblock.md) |
| ACF | [acf.md](docs/agents/acf.md) |
| Amelia | [amelia.md](docs/agents/amelia.md) |
| FunnelKit | [funnelkit.md](docs/agents/funnelkit.md) |
| FluentCRM | [fluentcrm.md](docs/agents/fluentcrm.md) |
| MailPoet | [mailpoet.md](docs/agents/mailpoet.md) |
| Polylang, page text | [polylang.md](docs/agents/polylang.md) |
| TranslatePress | [translatepress.md](docs/agents/translatepress.md) |
| TablePress | [tablepress.md](docs/agents/tablepress.md) |
| Tutor LMS | [tutor.md](docs/agents/tutor.md) |
| LifterLMS | [lifterlms.md](docs/agents/lifterlms.md) |
| The Events Calendar | [events-calendar.md](docs/agents/events-calendar.md) |
| Code Snippets, Site Kit, Redirection, CPT UI, Pods, SMTP plugins, LiteSpeed, Wordfence, Flamingo, Ultimate Member, WPForms, Yoast | [plugin-integrations.md](docs/agents/plugin-integrations.md) |

Agent-facing skills for driving the MCP tools are in `pro/skills/*/SKILL.md`; repository skills are in `.claude/skills/`.
