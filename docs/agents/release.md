# Release, packaging, free/pro split

Zip builds, Freemius, updater, release finish, repository topology, packaging traps. The fourth of the "four traps" below (the queried object in Themer elements) is in themer.md.

## Compatibility before packaging

Run the Compatibility workflow for the exact release candidate of each affected edition. Ordinary pull requests test the minimum, reference and upper PHP configurations. Release branch pull requests, pushes to main or release branches, nightly schedules and manual runs test PHP 8.1 through 8.5 against WordPress 6.9, 7.0, 7.1 and 7.2. Check all 20 results per edition. A local branch alone cannot trigger a hosted run. When working locally, record any outstanding hosted checks before publication.

Free and Lite run without submodules. The private Pro workflow checks out the public main branch by default. For a coordinated release, dispatch it on the private revision with the reviewed public commit in `public_sha`. The job checks the public gitlink against the selected private revision before loading Pro. Keep private source, logs and caches out of public workflows. Never pair untrusted PR code with the overlay.

Each job verifies WordPress core, installs the adapter on a fresh site, activates the selected edition, executes the post types ability, checks the MCP route and deactivates the plugin. The PHP 8.3 and WordPress 7.2 job also checks parity, PCOV, the admin build, styles and class maps. Free and Pro also run JS lint and Jest. For Lite run `npm run lint:js` and `npm test -- --ci --runInBand` locally before packaging. Keep the private Lite JS tests and configs out of Git. The Free and Pro integration runs use disposable MySQL 8.4 and a loopback Apache CGI fixture without parallel workers. Never point fixture variables at a development or production database. These source checks complement the exact ZIP, licensed feature, browser, authenticated MCP and Gateway checks below.

## Packaging notes

**Free and Pro active together (3.23.4, local, 2026-12-20).** Free yields before it loads anything, but Pro's Jetpack Autoloader then loads `vendor/autoload_packages.php` of the first active plugin with the latest version, which is the FREE folder when Free is listed first (always, when Free is network-active). Both zips came from one `vendor/`, so the shared namespace hash was a fatal "Cannot declare class ... Autoloader" on every request, in 3.23.3 and older too. Now the committed `vendor/` is `jpEmcpToolsFree` and `build-release.sh` renames the Pro tree to `jpEmcpToolsPro` with `tests/support/set-autoloader-edition.php`; `verify-release-zip.sh` counts the 15 files. After any Composer run that rewrites `vendor/jetpack-autoloader/` run that script with `vendor free` (`FreeProCoexistenceTest` fails otherwise). Lite has its own suffix. `emcp_tools_retire_free_copy()` replaces `emcp_tools_retire_sibling()`, under a new name because an old Free copy defines the old one first; it leaves a network-active Free alone when Pro is active on one site only.

**Four traps this release caught, all silent-failure shaped:**
- **`emcp_pro_fs()` is defined NOWHERE.** Six files called it. Five wrote `function_exists(...) && ! ...`, which fails OPEN, so their licence gate was inert. One wrote `! function_exists(...) || ...`, which fails CLOSED, so all 7 Pro dynamic sources never registered on any site. **The accessor is `emcp_tools_fs()`.** Guard: `pro/tests/unit/Bootstrap/ProLicenseAccessorTest.php`.
- **`pro-manifest.txt` and the Pro loader's file list are two different lists.** `class-themer-dynamic-pro.php` was in the manifest (so it shipped) but not in `EMCP_Tools_Pro_Loader::FILES`, so it never loaded, and the `class_exists` guard at its call site made that silent. Same guard test pins both directions.
- **`printf "$listing" | grep -q` under `set -o pipefail` inverts.** grep -q exits on first match, printf takes SIGPIPE, pipefail calls the pipeline failed. In `tools/verify-release-zip.sh` this made the **Pro-leak gate report "no leak"**. Plus `pro-manifest.txt` is CRLF, so `read -r p` left a `\r` on every entry and matched nothing: the gate was a no-op on every Windows checkout. Fixed with here-strings + CR strip + a canary that hard-fails if the matcher stops finding something that IS in the zip.

## Build & Development Commands

The plugin uses WordPress core, Elementor, the core Abilities API, and a **bundled** copy of the MCP Adapter. Since v3.2.0 the adapter is a committed Composer runtime dependency (`wordpress/mcp-adapter` + `automattic/jetpack-autoloader` + `wordpress/php-mcp-schema`) under `vendor/`, loaded via the Jetpack Autoloader (`vendor/autoload_packages.php`) by `EMCP_Tools_Adapter_Bootstrap::ensure()`. Run `composer install` to restore dev tooling (phpunit) — only the runtime `vendor/` subset is committed/shipped (per-package `tests/`/`.github/`/`docs` and dev packages are git-ignored).

For plugin review tooling, the `.claude/skills/wp-plugin-review/scripts/setup_tools.sh` script installs PHPCS, WPCS, PHPStan, and PHPUnit.

### Release build (free/pro split)

- **Admin UI source (from 3.19 builds, user decision 2026-10-01).** The free zip ships only runtime files: no `admin-src`, `admin-build`, `package.json`, `package-lock.json`, `webpack.config.js` or `.nvmrc`. It is downloaded from GitHub next to the public repo, which satisfies GPLv2 section 3, and `readme.txt` says where the source is. The Pro zip keeps all of them plus `admin-src-pro`, because Pro buyers have no other copy. `verify-release-zip.sh` fails a free zip that carries them and a Pro zip that lacks them. The published 3.18.0 free zip still has them and was deliberately not re-uploaded.
- **Free zip** (`emcp-tools-X.Y.Z.zip`, GitHub release): built from the public repo **excluding `pro/`, `tests/`, `tools/`, `skills/`** (plus the usual `.*`, `docs/`, `composer.json`/`composer.lock`, etc.). **`vendor/` IS shipped** (v3.2.0+): the MCP adapter is a committed Composer dep loaded via the Jetpack Autoloader, so `git archive HEAD` includes the runtime `vendor/` subset automatically — do NOT prune `vendor/` in the build. Dev tooling stays git-ignored and never reaches the archive. No `.emcp-pro` marker.
- **Pro zip** (`emcp-pro-X.Y.Z.zip`, Freemius): the free tree with **`pro/*` overlaid onto plugin paths** (`cp -r pro/includes/. includes/`, `cp -r pro/assets/. assets/`), plus `skills/` and the `.emcp-pro` marker. `pro/tests` + `pro/tools` are NOT shipped.
- **Always run** `tools/verify-release-zip.sh <zip> pro-manifest.txt` on the free zip (hard-fails on any Pro-path leak) and `tools/verify-release-zip.sh <pro-zip>` on the Pro zip. `tools/` lives in the `pro/` submodule.

### Freemius policy (do NOT regress)

Freemius has **no separate free-zip upload** — it auto-generates a free build from the premium upload. Since that generated build is derived from the premium tree, it would contain Pro source. Therefore: **upload the premium zip only, and keep the auto-generated free build UNRELEASED on Freemius.** Free distribution **and updates** happen via **GitHub only** (`is_org_compliant => false` means the SDK would otherwise serve Freemius updates to connected free installs). The generated free zip is reachable only from the private Developer Dashboard — never publish/Release it.

**Free-tier in-dashboard updates (`EMCP_Tools_GitHub_Updater`, `includes/class-github-updater.php`, free tree).** Since free installs get neither wordpress.org nor Freemius updates, this class bridges GitHub releases into WordPress's native plugin-update flow so free users see "update available" on Dashboard → Updates / the Plugins screen and can one-click update (auto-updates too). It hooks `pre_set_site_transient_update_plugins` (inject the update when the latest release tag > `EMCP_TOOLS_VERSION`), `plugins_api` (the "View details" modal, rendered from the release body), and `upgrader_source_selection` (rename the extracted `emcp-tools/` folder to the installed plugin dir). The latest-release lookup (`api.github.com/repos/msrbuilds/elementor-mcp/releases/latest`) is transient-cached (6h ok / 2h on failure) to respect GitHub's unauthenticated rate limit, skips drafts/pre-releases, and selects the `emcp-tools-*.zip` asset (never the Pro zip, which is never on GitHub). **It self-disables on premium builds** (the `.emcp-pro` marker / `emcp_tools_fs()->is_premium()`) so it never fights Freemius. **Release dependency:** every GitHub release MUST attach the built free zip named `emcp-tools-<ver>.zip` (already the documented release step) — the updater keys off that asset name.

### Release finish (always, after tag + GitHub release + Freemius upload)

**Release article links are mandatory.** When publishing a release blog post, add its version-to-URL mapping to the website `src/data/release-blogs.json`. Verify the homepage Latest updates card and the full changelog both show the article link. Publishing the blog alone does not add these links.

Every release ends with a **FB launch post + banner copy** — this is a standing part of the release process, not optional. Save it to the session memory as `social-post-X.Y.Z.md`. Format: FB group only, plain-text/emoji (no markdown); the banner is a **sentence-case tagline + a CAPS bullet row** of the headline features; flat design (no gradients — the brand's design rule). Follow the shape of the prior posts. Also push an empty commit to the website repo so Dokploy regenerates the changelog cards from the pushed `CHANGELOG.md`.

## Repository topology (free/pro split — 2026-07-02)

The plugin is split across **two repos** so no Pro-tier source ships in any free artifact:

- **`msrbuilds/elementor-mcp`** (public) — the free plugin + source of truth for all free-tier code.
- **`msrbuilds/emcp-pro`** (**private**) — the Pro overlay, mounted as a **git submodule at `pro/`**. Mirrors plugin paths (`pro/includes/…`, `pro/assets/…`) plus `tests/`, `tools/`, and `skills/`.

**Loader.** `includes/class-pro-loader.php` (`EMCP_Tools_Pro_Loader`, a free class) is the single boundary that conditionally loads Pro units. `path()`/`url()` resolve each Pro file **dual-root**: from the plugin root (premium build, where `pro/*` is overlaid) or from `pro/<rel>` (dev checkout with the submodule). The free plugin runs with `pro/` absent — every Pro `require`/instantiation is guarded by `file_exists`/`class_exists`, and each Pro unit still self-gates on `can_use_premium_code()`.

**Classification rule.** A file belongs in `pro/` **only if every consumer is Pro**. Anything a free file references stays free (its Pro-only methods stay license-gated). `pro-manifest.txt` (public repo root) is the authoritative Pro-path list; the build + `tools/verify-release-zip.sh` Pro-leak gate consume it.

**Dev workflow.** Clone with `--recurse-submodules` (Pro devs only; free clones can't fetch the private submodule and just get the free plugin). Edit Pro code directly in `pro/` — no in-place copies, no sync. Run tests from the plugin root: `phpunit` (config points at `pro/tests`). Verified counts: Pro present = 134 abilities; free (`pro/` absent) = 115.

**History note.** Pre-split Pro code remains in the public repo's *history* (HEAD-only removal, by decision). The AI-chat crypto was reviewed — no hardcoded secrets, keys derive from per-site `AUTH_KEY` — so nothing exploitable was disclosed. See `pro/SECURITY.md`.
