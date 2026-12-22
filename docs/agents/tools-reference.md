# Tool reference

Tool tables and historic counts. The live list is `EMCP_Tools_Admin::get_all_tools()`.

MCP Tools for WordPress & Page Builders Plugin — a WordPress plugin that extends the official WordPress MCP Adapter to expose Elementor data, widgets, structures, and methods as MCP (Model Context Protocol) tools. This enables AI tools (Claude, Cursor, etc.) to create and manipulate Elementor page designs programmatically via up to ~130 MCP tools (scales with environment; see live-verified counts below). **v3.0.0 is the first major release of the rebranded EMCP Tools and bundles the whole step beyond Elementor as a single release** (previous release: 2.2.0): (1) the MCP namespace + server route renamed `elementor-mcp` → `emcp-tools`; (2) the 62 per-widget convenience tools folded into a catalog-backed model (5 widget tools), so the active surface is far smaller while every widget remains reachable; (3) **domain 1 — 8 general-WordPress Content tools** (create/read/update/list/delete posts of any type, plus taxonomy and post-type discovery) built on WP core, never touching `_elementor_data`; (4) **domain 2 — 2 WordPress Settings tools** (`get-settings`/`update-settings`) over a curated, typed allowlist of core WordPress settings; (5) **domain 3 — 13 WordPress Plugins & Themes tools** (discover/install/update/activate/delete plugins and themes; wordpress.org-only; writes disabled-by-default); (6) **domain 4 — 3 WordPress Media Library tools** (`get-media`/`update-media`/`delete-media`) to fetch attachment detail, edit metadata, and delete attachments — `delete-media` ships disabled-by-default and requires `confirm:true`; (7) **domain 5 — 4 WordPress Users tools** (`list-users`/`get-user`/`create-user`/`update-user`) for safe user management — reads enabled-by-default, writes disabled-by-default, no delete/role-change tool, administrators untouchable via MCP; (8) **domain 7 — 6 Filesystem tools** (`read-file`/`list-directory`/`search-files` enabled-by-default; `write-file`/`edit-file`/`delete-file` disabled-by-default) confined to ABSPATH, writes auto-backed-up and audit-logged, `wp-config.php`/`.htaccess` refused, `edit_files` capability enforced; and (9) **domain 8 — 6 Database tools** (`list-tables`/`describe-table`/`query` read-only enabled-by-default; `insert-row`/`update-rows`/`delete-rows` structured/parameterized writes disabled-by-default) — read path bounded by a read-only-SQL validator, writes use `$wpdb` (no raw write-SQL/DDL), refuse `wp_users`/`wp_usermeta`, force a WHERE clause, snapshot a before-image to an audit log. The Performance domain also gains a **Security & Malware Scanner** (`scan-security`) — the security counterpart to the Performance Analyzer — a read-only, self-contained scan across malware heuristics, core-file integrity, hardening, and outdated/abandoned software that returns a scored report; it registers unconditionally and is enabled by default.

**Prior status: v3.0.0 — All phases implemented (P0/P1/P2) plus Elementor 4.0 atomic elements, top-level admin menu, the catalog-backed widget consolidation, the namespace rename, and the seven beyond-Elementor domains (8 WordPress Content tools + 2 WordPress Settings tools + 13 WordPress Plugins & Themes tools + 3 WordPress Media Library tools + 4 WordPress Users tools + 6 Filesystem tools + 6 Database tools), all shipping together as the single 3.0.0 release.** Foundation layer, query tools, page CRUD, layout, the 5 catalog-backed widget tools, template, global, composite tools, stock images, SVG icons, custom code tools, 13 atomic element tools for Elementor 4.0+, 8 general-WordPress content tools, 2 WordPress settings tools, 13 plugins & themes tools, 3 media library tools, 4 WordPress users tools, 6 filesystem tools, 6 database tools, the Security & Malware Scanner (`scan-security`, the security counterpart to the Performance Analyzer), and a curated essentials filter (Low-tools mode, now largely obsolete after the consolidation).

**Tool counts by configuration (REGISTERED counts. The 4.1.4/Pro-4.1.2 baseline was live-verified via `WP_Abilities_Registry` on 2026-07-05 [Pro+atomic = 138 emcp + 3 core = 141 after the v3.1.0 Gutenberg tools]; v3.3.0 then adds 11 always-on tools — 1 snapshot + 3 transactions + 2 search + 3 content-mirror + 2 nav-menu — in every configuration, giving the numbers below. Each total = `emcp-tools/*` + the 3 surfaced `core/*` abilities):**
- Free Elementor only: **128** (125 emcp + 3 core) — **104** active by default
- Free Elementor + Elementor 4.0+ atomic: **142** (139 + 3) — **118** active by default
- With Elementor Pro: **138** (135 + 3) — **99** active by default
- With Elementor Pro + Elementor 4.0+: **152** (149 + 3) — **113** active by default
- With Pro + WooCommerce + Elementor 4.0+: **152** — WooCommerce widgets are reached through `add-pro-widget` (catalog tier `woo`), so they add **no** new tools.
- Low-tools mode: **removed in v3.2.0** (superseded by Compact tool mode, the Tools-tab dispatcher toggle). The catalog-backed consolidation already keeps the surface well under common client caps; clients that still cap tool counts use Compact tool mode.

> **v3.1.0 adds the 10 always-on Gutenberg block tools** (`list-blocks`, `get-block-schema`, `get-post-blocks`, `list-patterns`, `add-block`, `update-block`, `remove-block`, `move-block`, `duplicate-block`, `insert-pattern`) — config-independent, **+10 registered and +10 active-by-default in every configuration** (all enabled by default; only `remove-block` is badged destructive). v3.1.0 also brings the **AI Chat editor FAB to the Gutenberg block editor** (`EMCP_Tools_Gutenberg_Editor`, a Pro AI-Chat-module feature; adds no MCP tools).

> **v3.3.0 adds 11 always-on MCP tools** (all free, all enabled-by-default, config-independent, already reflected in the bullets above): `get-page-snapshot` (1); `list-changes`/`get-change`/`rollback-change` (3); `search-content`/`reindex-search` (2); `export-content`/`restore-content`/`list-content-exports` (3); `menu-read`/`menu-write` (2). Because none ship disabled-by-default, the **39 disabled-by-default** count is unchanged. New free classes: `EMCP_Tools_Page_Snapshot`, `EMCP_Tools_Change_Log`, `EMCP_Tools_Search_Ranker`/`_Index`, `EMCP_Tools_Content_Mirror`, `EMCP_Tools_Nav_Menu_Abilities` + the `[emcp_menu]` shortcode; the snapshot's `a11y`/`seo` sections are added by a Pro overlay (`EMCP_Tools_Page_Snapshot_Pro`) via the `emcp_tools_page_snapshot_sections` seam. New admin **History** tab (change ledger + one-click rollback). New DB table `{prefix}emcp_search_index` (dbDelta, version-gated) and option `emcp_tools_changelog` (capped). Public tests live in `tests/` (`-c tests/phpunit.xml`, 70 = 49 ACF + 13 nav-menu + 8 mcpb); the pro suite is 1043. The proxy (`bin/mcp-proxy.mjs`, pkg 1.9.0) gains a multi-site registry (node-tested via `bin/mcp-proxy.test.mjs`).

> The beyond-Elementor surface in v3.0.0 adds: 8 Content + 3 `core/*` + 2 Settings + 13 Plugins & Themes + 3 Media Library + 4 Users + 6 Filesystem + 6 Database = 45 tools. Of those 45, the 9 Plugins & Themes mutation tools, 1 Media Library delete tool, 2 Users write tools, 3 Filesystem write tools, and 3 Database write tools ship disabled-by-default (admin opts in on the Tools tab), so the net enabled-by-default addition is +27. Separately, the Performance domain is now effectively 2 read-only tools — the Performance Analyzer (`analyze-performance`) plus the Security & Malware Scanner (`scan-security`) — both enabled by default (+1 registered and +1 enabled-by-default in every configuration).

> **These are REGISTERED counts** (without ACF; when Advanced Custom Fields free/Pro is active, **+2 ACF dispatcher tools** register on top — `acf-read` + `acf-write`, exposing **15 ACF operations** [8 read on by default, 7 write off], the CPT/taxonomy operations needing ACF 6.1+, v3.2.1). **39 tools ship disabled-by-default** — SEO & Accessibility (**7**, Pro), Widget Builder (**8**, Pro), PHP Snippets / Sandbox (**6**, free), the **9** Plugins & Themes write tools, **1** `delete-media`, the **2** Users write tools, the **3** Filesystem write tools, and the **3** Database write tools — plus the **7** ACF write operations are off by default within `acf-write` (env-gated). So the typical **active** surface is up to 39 smaller until a user enables them on the Tools tab (e.g. Pro + Elementor 4.0+ = **141** registered, **102** active by default). Verified reconciliation: 141 registered − 12 currently-off writes (SEO/WB/PHP-Snippets) − 3 filesystem writes − 3 database writes = 123 in the live `tools/list` when SEO/Widget-Builder/PHP-Snippets are manually enabled.
>
> **What the v3.0.0 consolidation changed.** Every per-widget convenience tool (62) plus the old universal `add-widget` were removed; `add-free-widget` (always) and `add-pro-widget` (Pro only) were added. The 62 curated widgets are now catalog DATA (27 free / 30 pro / 5 woo) served by `EMCP_Tools_Widget_Catalog`, not individual tools. The widget portion of the per-turn `tools/list` dropped from ~18–20k tokens to ~1.2k (the five widget tool schemas total ~5 KB). Verified end-to-end via the WP-CLI MCP stdio server: `tools/list` shows exactly the 5 widget tools and none of the 62 old names, and a real `add-container` → `add-free-widget` round-trip persists to `_elementor_data`.

See `PLAN.md` for the full architectural specification.

**Taxonomy term tools (3.20.0, free).** `list-terms`, `get-term`, `create-term`, `update-term`, `delete-term` (`EMCP_Tools_Taxonomy_Abilities`, `includes/abilities/class-taxonomy-abilities.php`, on the WordPress Content card; delete ships off, defaults v64) work on any registered taxonomy through `EMCP_Tools_Term_Api` (`includes/taxonomy/`, unit tests swap in `Fake_Term_Api` from `pro/tests/unit/taxonomy/support.php`, suite `Taxonomy`). Permissions are the taxonomy's own caps plus the `edit_term` / `delete_term` meta caps (core maps `delete_term` on a default term to `do_not_allow`); reads of a non-public taxonomy need `manage_terms` (custom taxonomies default `assign_terms` to `edit_posts`), `get-term` never returns protected (underscore) meta, writes refuse taxonomies without `show_ui` (`nav_menu`, `post_format`, `wp_theme`: `taxonomy_not_editable`), and History undo checks the undoing user's term caps in `EMCP_Tools_Term_History::authorize()`, because the change log's own `authorize_rollback_target()` only knows posts (`cannot_rollback_target`; the live smoke undoes as an Author to prove it). History is `EMCP_Tools_Term_History` (rollback type `term`, domain `terms` in the content kind) on the change log's add-on filters. Decisions on `wp_delete_term()`'s side effects: it deletes nav menu items linking to the term, so `delete-term` and a create undo refuse a term a menu links to (`term_in_menu`); it moves child terms up a level and gives objects left with no term the taxonomy's default term, so a delete undo restores the term under its original `term_id` and `term_taxonomy_id` (direct inserts when both ids are free, else `wp_insert_term()`), its meta and assignments, puts back children still at the moved-to level, and takes off the default term only where it is the object's only term. A restore whose parent is gone answers `linked_unavailable`, a slug another term took `slug_taken`, both with nothing written. Category counts include published posts only, so a live count check needs a published post. Live: `EMCP_CHANGES_NS=tax$RANDOM wp eval-file pro/tests/smoke/taxonomy-terms-smoke.php --user=1` (cleans up its terms, posts, menu and History namespace).

## All Implemented Tools (130 registered with Pro + Elementor 4.0+; 127 `emcp-tools/*` + 3 `core/*` — see counts above)

### Gutenberg Blocks (10 tools, always-on, v3.1.0)

Block-editor counterpart to the Elementor family — minimal + systematic (no per-block tools). Pure WordPress core (no Elementor dependency); registered always-on next to the WordPress Content tools. Raw block markup in/out; existing blocks are addressed by an **index path** (`[2,1]`) obtained from `get-post-blocks`. `EMCP_Tools_Block_Tree` (`includes/class-block-tree.php`) parses (`parse_blocks`) → navigates by path → mutates → serializes (`serialize_blocks`), preserving container wrapper markup (it keeps the leading/trailing `innerContent` chunks and re-distributes null child placeholders); `EMCP_Tools_Gutenberg_Abilities` (`includes/abilities/class-gutenberg-abilities.php`) is the thin ability layer. Surfaced under a new **Gutenberg** tab on the Tools admin page (`platform => 'gutenberg'` in `platform_tabs()` + the `gutenberg_blocks` catalog category). All 10 enabled by default (`remove-block` badged destructive). The Gutenberg editor FAB steers the AI to prefer these incremental tools over a full `update-post` rewrite. Tests: `pro/tests/unit/Gutenberg/` (a `Gutenberg` phpunit suite).

| Ability Name | Purpose |
|---|---|
| `emcp-tools/list-blocks` | Compact index of registered block types (name, title, category); `category`/`search` filters. Read-only. |
| `emcp-tools/get-block-schema` | A block's attributes + supports + a markup example (`name` or `names[]` batch). Read-only. |
| `emcp-tools/get-post-blocks` | A post's parsed block tree with an index path per block. Read-only. |
| `emcp-tools/list-patterns` | Registered block patterns (name, title, categories, description). Read-only. |
| `emcp-tools/add-block` | Insert raw block markup at a position (append/prepend/before/after/inside). |
| `emcp-tools/update-block` | Replace the block at an index path with new markup. |
| `emcp-tools/remove-block` | Delete the block at an index path (destructive). |
| `emcp-tools/move-block` | Move a block to a new position. |
| `emcp-tools/duplicate-block` | Clone the block at a path; insert the copy after it. |
| `emcp-tools/insert-pattern` | Insert a registered pattern's markup at a position. |

### P0 — Query/Discovery (7 read-only)

| Ability Name | Purpose |
|---|---|
| `emcp-tools/list-widgets` | Compact catalog index of widgets; filter by `tier`/`category`/`search` (v3.0.0) |
| `emcp-tools/get-widget-schema` | Curated `params` for a widget by default (or `types[]` batch); `full:true` returns the raw auto-generated control schema (v3.0.0) |
| `emcp-tools/get-page-structure` | Element tree for a page (containers, widgets, nesting) |
| `emcp-tools/get-element-settings` | Current settings for a specific element on a page |
| `emcp-tools/list-pages` | All Elementor-enabled pages/posts |
| `emcp-tools/list-templates` | Saved Elementor templates from the template library |
| `emcp-tools/get-global-settings` | Active kit/global settings (colors, typography, spacing) |

### WordPress Content (beyond Elementor) — v3.0.0 (8 tools + 3 surfaced core abilities)

The plugin's first step beyond Elementor: general WordPress content management over MCP. Built entirely on WP core functions (`wp_insert_post`, `wp_update_post`, `get_post`, `WP_Query`, `wp_set_object_terms`, etc.) — these tools **never touch `_elementor_data`**. Every returned post carries an `is_elementor` flag so an agent knows to switch to the Elementor tools for builder pages. Capability-gated and **enabled by default**. Featured image + custom-field meta are parameters of create/update (not separate tools). `delete-post` trashes by default (pass `force` to permanently delete).

| Ability Name | Purpose |
|---|---|
| `emcp-tools/list-post-types` | Discovery: list registered public post types (read-only) |
| `emcp-tools/list-taxonomies` | Discovery: list registered taxonomies and their object types (read-only) |
| `emcp-tools/create-post` | Create a post/page/CPT — title, content (classic HTML or block markup), status, slug, author, terms, custom fields, featured image |
| `emcp-tools/get-post` | Read a single post by ID (read-only; includes `is_elementor` flag) |
| `emcp-tools/update-post` | Update an existing post's fields, terms, custom fields, and featured image |
| `emcp-tools/list-posts` | List/query posts of any type with filters (read-only) |
| `emcp-tools/delete-post` | Delete a post — trashes by default; `force:true` permanently deletes (destructive) |
| `emcp-tools/set-post-terms` | Assign taxonomy terms to a post |

Additionally, WordPress core's three read-only context abilities — `core/get-site-info`, `core/get-user-info`, `core/get-environment-info` — are now **surfaced on the EMCP server** so agents can read site/user/environment context without a separate connection.

### WordPress Plugins & Themes — domain 3 (13 tools, v3.0.0)

Discover and manage WordPress plugins and themes over MCP — built on WP core upgrader APIs (`get_plugins`, `activate_plugin`, `delete_plugins`, `Plugin_Upgrader`, `Theme_Upgrader`, `plugins_api`, `themes_api`, `switch_theme`, etc.). Installs are **wordpress.org-only** (by slug; no arbitrary URLs accepted). All 13 tools are enabled-by-default only for the 4 read/search tools; the **9 mutation tools ship disabled-by-default** (admin opts in on the Tools tab).

**Safety model:**
- `EMCP_Tools_Package_Guard` — shared guard class; protected-plugin list (`EMCP_TOOLS_BASENAME`, `elementor/elementor.php`, `elementor-pro/elementor-pro.php`); active-plugin/active-theme checks; direct-filesystem gate (`get_filesystem_method()` must return `'direct'` — otherwise a clean WP_Error is returned instead of hanging on an FTP-credential prompt); on-demand wp-admin upgrader includes; quiet `Automatic_Upgrader_Skin` (messages captured, not echoed)
- Per-op capability gating: `activate_plugins` for list/activate/deactivate; `install_plugins`/`install_themes` for install/search; `update_plugins`/`update_themes` for update; `delete_plugins`/`delete_themes` for delete; `switch_themes` for list-themes/switch-theme
- EMCP Tools, Elementor, and Elementor Pro can **never** be deactivated or deleted via MCP
- The active plugin/theme is protected from delete

| Ability Name | Purpose |
|---|---|
| `emcp-tools/list-plugins` | List installed plugins with active/inactive status, version, update-available flag, and protected marker (read-only) |
| `emcp-tools/search-plugins` | Search the wordpress.org plugin directory by keyword — returns slug, name, version, rating, requirements (read-only) |
| `emcp-tools/install-plugin` | Install a plugin from wordpress.org by slug; optionally activate after install |
| `emcp-tools/activate-plugin` | Activate an installed plugin by file path or folder slug |
| `emcp-tools/deactivate-plugin` | Deactivate a plugin; refuses EMCP Tools and Elementor |
| `emcp-tools/update-plugin` | Update an installed plugin to the latest wordpress.org version; reports up-to-date when no update is pending |
| `emcp-tools/delete-plugin` | Permanently delete an inactive, unprotected plugin (direct FS required) |
| `emcp-tools/list-themes` | List installed themes with active status, version, update-available flag, and protected marker (read-only) |
| `emcp-tools/search-themes` | Search the wordpress.org theme directory by keyword (read-only) |
| `emcp-tools/install-theme` | Install a theme from wordpress.org by slug (direct FS required) |
| `emcp-tools/switch-theme` | Switch the active theme by stylesheet slug |
| `emcp-tools/update-theme` | Update an installed theme to the latest wordpress.org version (direct FS required) |
| `emcp-tools/delete-theme` | Permanently delete an inactive, unprotected theme (direct FS required) |

### WordPress Media Library — domain 4 (3 tools, v3.0.0)

Manage existing Media Library attachments over MCP — built on WP core attachment functions (`get_post`, `wp_get_attachment_metadata`, `wp_get_attachment_image_src`, `wp_get_attachment_url`, `wp_update_post`, `update_post_meta`, `wp_delete_attachment`). `get-media` and `update-media` are **enabled by default**; `delete-media` ships **disabled-by-default**.

**Three-way delete gate:** `delete-media` requires (1) it is enabled in the Tools tab (disabled-by-default), (2) the caller has `delete_post` on the attachment ID, and (3) an explicit `confirm:true` in the tool input. WordPress bypasses Trash for media unless the `MEDIA_TRASH` constant is defined — so deletion is effectively permanent on most sites. Pass `force:true` to skip Trash even when `MEDIA_TRASH` is on. URL uploads continue to use the existing `sideload-image`.

| Ability Name | Purpose |
|---|---|
| `emcp-tools/get-media` | Full detail for one attachment — every registered image size (URL + dimensions), mime type, filesize, alt text, caption, description, raw attachment metadata. Read-only (`edit_posts`). |
| `emcp-tools/update-media` | Edit an attachment's title, alt text, caption, and/or description. Only fields passed in the input change (`edit_post` on attachment ID). |
| `emcp-tools/delete-media` | Delete an attachment; **destructive and effectively permanent**; disabled-by-default; requires `confirm:true`; pass `force:true` to skip Trash even when `MEDIA_TRASH` is defined (`delete_post` on attachment ID). |

### WordPress Users — domain 5 (4 tools, v3.0.0)

Safe user management over MCP — built on WP core user functions (`WP_User_Query`, `get_userdata`, `wp_insert_user`, `wp_update_user`, `wp_generate_password`, `wp_send_new_user_notifications`, `get_role`, `user_can`). The security boundary is the design itself: no delete-user tool, no role-change tool, passwords are auto-generated and emailed (never returned), and a strict privilege guard means agents can only create non-admin accounts and can never edit any user with admin-level capabilities.

**Privilege guard:** A protected-capability set (`manage_options`, `promote_users`, `edit_users`, `delete_users`, `manage_network`) is checked against both role capabilities (`role_has_admin_caps`) and the target user's actual capabilities (`user_has_admin_caps`). Any role or user that holds one of these caps is off-limits via MCP. `list-users`/`get-user` are **enabled by default** (`list_users`); `create-user`/`update-user` ship **disabled-by-default** (admin opts in on the Tools tab; `create_users`/`edit_users` caps).

| Ability Name | Purpose |
|---|---|
| `emcp-tools/list-users` | List WordPress users; filter by role or search text; paginated. Returns id, username, display name, email, roles, registration date, and post count. Never returns passwords or auth data. Read-only (`list_users`). |
| `emcp-tools/get-user` | Full profile detail for one user — adds first/last name, nickname, URL, description, and an `is_admin` flag (true = off-limits to `update-user`). Read-only (`list_users`). |
| `emcp-tools/create-user` | Create a new non-admin WordPress user. A strong password is auto-generated and emailed via `wp_send_new_user_notifications` — the password is **never returned**. Role defaults to `subscriber`; administrator and any admin-grade role are refused. (`create_users`) |
| `emcp-tools/update-user` | Update a non-admin user's profile (email, first/last name, display name, nickname, URL, description). Cannot change roles or passwords; refuses any user with admin-level capabilities. (`edit_users`) |

### P1 — Page CRUD (5 tools)

| Ability Name | Purpose |
|---|---|
| `emcp-tools/create-page` | Create a new WP page/post with Elementor enabled |
| `emcp-tools/update-page-settings` | Update page-level Elementor settings (background, padding, etc.) |
| `emcp-tools/delete-page-content` | Clear all Elementor content from a page (destructive) |
| `emcp-tools/import-template` | Import JSON template structure into a page |
| `emcp-tools/export-page` | Export page's full Elementor data as JSON |

### P1 — Layout (4 tools)

| Ability Name | Purpose |
|---|---|
| `emcp-tools/add-container` | Add a flexbox container (top-level or nested) |
| `emcp-tools/move-element` | Move an element to a new parent/position |
| `emcp-tools/remove-element` | Remove an element and all children (destructive) |
| `emcp-tools/duplicate-element` | Duplicate element with fresh IDs |

### Widgets — catalog-backed (5 tools, v3.0.0)

The 62 per-widget convenience tools and the old universal `add-widget` were removed in v3.0.0. They are replaced by a **catalog-backed** model: the 62 widgets' tiers, categories, and curated params now live as DATA in `includes/widgets/` (`class-widget-catalog.php` + `catalog-{free,pro,woo}.php`, 27 free / 30 pro / 5 woo), served by `EMCP_Tools_Widget_Catalog`. No capability is lost — every widget and every curated parameter is still reachable through **discover → inspect → act**, and any valid Elementor control passes straight through. This cuts per-turn widget tool-list context ~10× (~18–20k → ~2k tokens).

| Ability Name | Purpose |
|---|---|
| `emcp-tools/list-widgets` | Compact catalog index of widgets; filter by `tier`/`category`/`search`. Step 1 of discover → inspect → act. |
| `emcp-tools/get-widget-schema` | Curated `params` for a widget (or `types[]` batch); `full:true` for the raw control schema. |
| `emcp-tools/add-free-widget` | Add any free/core widget by type (always registered; folds the old `add-widget`). |
| `emcp-tools/add-pro-widget` | Add an Elementor Pro / WooCommerce widget by type (registered only when Elementor Pro is active). |
| `emcp-tools/update-widget` | Update settings on an existing widget. |

### P2 — Templates (2 tools)

| Ability Name | Purpose |
|---|---|
| `emcp-tools/save-as-template` | Save a page or element as reusable template |
| `emcp-tools/apply-template` | Apply a saved template to a page |

### P2 — Global Settings (2 tools)

| Ability Name | Purpose |
|---|---|
| `emcp-tools/update-global-colors` | Update site-wide color palette in Elementor kit |
| `emcp-tools/update-global-typography` | Update site-wide typography in Elementor kit |

### P2 — Composite (1 tool)

| Ability Name | Purpose |
|---|---|
| `emcp-tools/build-page` | Create complete page from declarative structure in one call |

### Media Library (4 tools total — 1 legacy + 3 domain-4 additions, v3.0.0)

| Ability Name | Purpose |
|---|---|
| `emcp-tools/list-media` | List/search images already in the WordPress Media Library (the site's own uploads). Optional `search` matches title, alt text, caption, and description; `mime_type` / pagination / sort filters. Read-only WP_Query, no HTTP. ([#25](https://github.com/msrbuilds/elementor-mcp/issues/25)) |
| `emcp-tools/get-media` | Full detail for one attachment — every registered image size (URL + dimensions), mime type, filesize, alt text, caption, description, raw attachment metadata. Read-only. (v3.0.0) |
| `emcp-tools/update-media` | Edit an attachment's title, alt text, caption, and/or description. Only fields passed change. (v3.0.0) |
| `emcp-tools/delete-media` | Delete an attachment; **destructive and effectively permanent**; disabled-by-default; requires `confirm:true`. (v3.0.0) |

### WordPress Users — domain 5 (4 tools, v3.0.0)

| Ability Name | Purpose |
|---|---|
| `emcp-tools/list-users` | List WordPress users (admin-only); filter by role/search; paginated. Never returns passwords or auth data. Read-only, enabled by default. |
| `emcp-tools/get-user` | Full profile detail for one user plus an `is_admin` flag. Read-only, enabled by default. |
| `emcp-tools/create-user` | Create a new non-admin user; auto-generates a password and emails a set-password link — password never returned. Admin-grade roles refused. Disabled-by-default. |
| `emcp-tools/update-user` | Edit a non-admin user's profile fields only (no role/password change; admins refused). Disabled-by-default. |

### Stock Images (3 tools)

| Ability Name | Purpose |
|---|---|
| `emcp-tools/search-images` | Search a stock provider (Unsplash / Pexels / Pixabay) for photos by keyword; optional `provider` param, else first connected. Needs a free API key for ≥1 provider on the Connection tab |
| `emcp-tools/sideload-image` | Download an external image URL into the WordPress Media Library |
| `emcp-tools/add-stock-image` | Search + sideload + add image widget to page in one call |

### Custom Code (4 tools)

| Ability Name | Purpose |
|---|---|
| `emcp-tools/add-custom-css` | Add custom CSS to a specific element or page-level (Pro only, uses `selector` keyword) |
| `emcp-tools/add-custom-js` | Add JavaScript to a page via HTML widget with auto `<script>` wrapping |
| `emcp-tools/add-code-snippet` | Create a site-wide Custom Code snippet for head/body injection (Pro only) |
| `emcp-tools/list-code-snippets` | List existing Custom Code snippets with locations and statuses (Pro only) |

### SEO & Accessibility Toolkit — Pro (7 tools, off by default)

Pro-only, registered only when `emcp_pro_fs()->can_use_premium_code()` (self-guarded like the brand-kit tools). All seven are **disabled-by-default** (the `seo_a11y` category in `get_all_tools()` carries the `pro` badge; the v2 defaults marker in `maybe_apply_default_disabled_tools()` seeds them into `elementor_mcp_disabled_tools` on upgrade — `Elementor_MCP_Admin::seo_a11y_tool_slugs()` is the canonical list). Users re-enable individual tools on the Tools tab. No external API — pure PHP over the Elementor data layer + SEO-plugin meta. The five audits/generators are **read-only**; the two fixers **mutate only when `apply: true`** (dry-run preview by default) and are reversible via Elementor revisions. Shared helpers: `Elementor_MCP_Content_Extractor` (normalized page view), `Elementor_MCP_Color_Contrast` (WCAG math), `Elementor_MCP_Seo_Meta` (Yoast/Rank Math/core).

| Ability Name | Purpose |
|---|---|
| `emcp-tools/audit-page-seo` | Scored on-page SEO report: H1 presence, title/meta length, canonical, heading hierarchy, image alts, internal links, word count, optional target-keyword usage |
| `emcp-tools/extract-keywords-from-content` | Frequency/TF-IDF-style keyword + bigram extraction from page text (stop-word filtered, no external service) |
| `emcp-tools/generate-meta-tags` | Proposes an SEO title (≤60) + meta description (≤155) from page content, keyword-front-loaded; proposal-only |
| `emcp-tools/generate-schema-markup` | Generates JSON-LD (Article / LocalBusiness / FAQPage / Service / Product); LocalBusiness takes a `business` object, FAQPage a `faqs` array; proposal-only |
| `emcp-tools/audit-page-a11y` | WCAG-oriented report: color contrast (best-effort, `inconclusive` when background unresolved), missing alts, heading order, generic/empty link text, form-label coverage |
| `emcp-tools/fix-color-contrast` | Proposes (and with `apply:true` writes) adjusted text colors so failing pairs meet WCAG AA. Dry-run by default; writes the resolved `*_color` setting via the data layer |
| `emcp-tools/add-alt-text-from-context` | Proposes (and with `apply:true` writes) alt text for images lacking it, derived from filename → nearest heading → page title. Dry-run by default; writes `_wp_attachment_image_alt` + the image widget's alt |
