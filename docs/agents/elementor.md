# Elementor

Stylesheets, revisions memory, Elementor's own MCP server, atomic elements, global classes.

**Elementor stylesheets around MCP writes (3.23.3, local, PR #223 by ustramooner, 2026-12-17).** `Document::save()` deletes `post-{id}.css` and its marker, the meta `_elementor_css`; the next page view builds the file only while the marker is missing. Until then cached HTML links to a 404. Rule: a write removes the marker and never the file. `EMCP_Tools_Elementor_Cache::keep_stylesheet()` wraps `save_page_data()` / `save_page_settings()`: a hard link beside the css folder (the site kit's save empties that folder) is linked back after the save, because `link()` never replaces a file a visitor's view built meanwhile; without hard links it is as before. The spare's name starts with its time, because a link shares the file's dates, and one left by a killed save is swept after an hour. The `wp_delete_file` filter is no substitute: only Elementor 4.4.3 deletes through it, older versions call `unlink()`. The PR itself built the file on every save; not kept, because (1) it took a median edit over HTTP from 0.7 s to 1.6 s on 180 KB pages, and (2) a widget registered only on page views (#143) is skipped by `render_css()`, and the marker then says the file is finished, so its styles never come back. Only `regenerate-css` (page scope) builds, through `write_post()`. Traps there: `Post::create()` returns one object per post for the whole process and its rules only accumulate, so use `new Post()`; a failed `file_put_contents()` goes unnoticed, so compare the file; a throw leaves `Performance::set_use_style_controls( true )` behind; the page settings model is cached per process (`models_cache`, private, dropped by reflection). Over REST Elementor emits the same rules in another order than a page view (editor-mode control stacks), over WP-CLI byte for byte the same. Elementor Pro's `loop-{id}.css` shares the marker, so loop templates are left alone. Site-wide clears (`files_manager->clear_cache()`, also run by every kit save) still delete the other pages' files. Tests: `ElementorPostCssTest` (fixture `elementor-post-css.php`).

**Large Elementor pages ran out of memory (3.23.0, local, #212).** The 512 MB fatal on writes to a 370 KB page was not the History ledger (one blob per save): WordPress's `wp_save_post_revision()` lists every revision with `get_children()`, which primes the meta cache of all of them, and Elementor keeps a full `_elementor_data` copy in each revision, so one save cost about revisions × page size (632 MB at 150 revisions; `class-wpdb.php:2324` is the SELECT fetch loop). `EMCP_Tools_Revision_Meta_Guard::run()` wraps `EMCP_Tools_Data::save_page_data()` and `save_page_settings()` and sets `update_post_meta_cache` false on revision queries of the saved post (`pre_get_posts`, which fires even with `suppress_filters`); revision code reads only the latest revision's meta, which loads on demand. Peak is flat now (276 MB at 400 revisions). Live: `pro/tests/smoke/ledger-memory-smoke.php [revisions] [kb]` (in-process peak; `EMCP_TRACE=1` prints the backtrace of large postmeta SELECTs) and `pro/tests/smoke/elementor-revisions-http.php` (a real MCP write on a 400-revision page; HTTP 500 without the guard under 512 MB). Other code that saves Elementor pages outside these two methods does not get the guard.

**Elementor's official MCP server (Elementor 4.3+, 2026-09-25).** Elementor core now bundles `wordpress/mcp-adapter` 0.6.1 (same as ours; the Jetpack Autoloader picks one) and registers `elementor-mcp-server` at `/wp-json/elementor/mcp` with 27 `elementor/*` abilities (20 exposed), Application Password auth, admin page slug `elementor-mcp`. Live-verified 2026-09-24/25 on msrplugins.test: no name, route, slug, CSS or script conflicts, and both servers read each other's edits. EMCP integrates through two of its seams, in `EMCP_Tools_Elementor_Editor_Sync` (`includes/class-elementor-editor-sync.php`, required by `class-elementor-data.php` itself because the public fixtures load the data layer alone): `guard()` applies `elementor/mcp/pre_execute_guard` at the top of `EMCP_Tools_Data::save_page_data()` / `save_page_settings()` (409 `elementor_editor_unsaved_changes`; Elementor's rule refuses only while ANOTHER user holds the post lock with unsaved changes, `wp_check_post_lock()` ignores the current user, so since 3.21.0 (#168) `guard()` also reads Elementor's own signals itself for any user, the current one included: the `_elementor_editor_unsaved_{id}` transient its heartbeat keeps (value = the editing user's id, 300 s) plus an `_edit_lock` younger than `wp_check_post_lock_window`, see `open_editor_user()`. Every non-read-only tool with a `post_id` registered while `EMCP_Tools_Page_Builders::$registering` is `elementor` gets an `ignore_open_editor` boolean (`EMCP_Tools_Schema_Compat::add_open_editor_override()`), which runs that call inside `EMCP_Tools_Elementor_Editor_Sync::with_override()`, skipping both checks; 41 tools on elementor-mcp.test. Elementor clears its unsaved transient on `elementor/document/after_save` when the saving user owns it, so an override write also unblocks later writes until the editor's next heartbeat. Live check: the transient appears only after the editor's heartbeat runs, `wp.heartbeat.connectNow()` forces it), and `mark_changed()` calls `Editor_Sync_State::set_mcp_mutation()` AFTER the save, because Elementor deletes the marker on `elementor/document/after_save`, which our native save fires. `EMCP_Tools_Site_Context::elementor_mcp_note()` adds a "## Elementor's own MCP server" block to the server instructions when `McpSettingsController::is_enabled()`, splitting work by server (and handing Elementor pages to Elementor's server when Elementor is not the builder selected in EMCP). Admin bar item renamed MCP to EMCP. Tests: `pro/tests/unit/regression/ElementorEditorSyncTest.php`, `pro/tests/unit/dispatcher/ElementorMcpNoteTest.php`.

### Atomic Elements — Elementor 4.0+ (13 tools)

These tools only register when Elementor >= 4.0 is detected. Legacy tools continue to work alongside them.

**Atomic elements use a typed props system (`$$type` wrappers) and a separate `styles` map for visual styling. The convenience tools handle this automatically — AI agents pass simple flat values.**

| Ability Name | Purpose |
|---|---|
| `emcp-tools/detect-elementor-version` | Returns Elementor version and whether atomic elements are supported. Call first to choose tool family. |
| `emcp-tools/add-atomic-widget` | Universal: add any atomic widget by type name with raw $$type settings |
| `emcp-tools/update-atomic-widget` | Universal: partial-merge update on an existing atomic widget's settings |
| `emcp-tools/add-atomic-heading` | Convenience: atomic heading (e-heading). Params: title, tag (h1-h6), link, css_id |
| `emcp-tools/add-atomic-paragraph` | Convenience: atomic paragraph (e-paragraph). Params: content, link, css_id |
| `emcp-tools/add-atomic-button` | Convenience: atomic button (e-button). Params: text, link, target_blank, css_id |
| `emcp-tools/add-atomic-image` | Convenience: atomic image (e-image). Params: image_id, image_url, alt, link, css_id |
| `emcp-tools/add-atomic-svg` | Convenience: atomic SVG (e-svg). Params: svg_id, svg_url, css_id |
| `emcp-tools/add-atomic-youtube` | Convenience: atomic YouTube embed (e-youtube). Params: video_url, css_id |
| `emcp-tools/add-atomic-video` | Convenience: atomic self-hosted video (e-self-hosted-video). Params: video_url, video_id, css_id |
| `emcp-tools/add-atomic-divider` | Convenience: atomic divider (e-divider). Params: css_id |
| `emcp-tools/add-flexbox` | Atomic flexbox container (e-flexbox). Params: direction, justify, align, gap, wrap, tag, padding, background_color |
| `emcp-tools/add-div-block` | Atomic div-block container (e-div-block). Params: tag, padding, background_color |

### Global Classes — Class Manager (1 tool, Elementor 4.0+)

Registers only when Elementor's `Global_Classes_Repository` exists (Elementor 4.0+). Read-only (`edit_posts`); resolves the `g-` style IDs applied to elements. Implemented in `includes/abilities/class-global-classes-abilities.php`; uses Elementor's own repository + `EMCP_Tools_Atomic_Props::unwrap()` to flatten the `$$type` CSS props. ([#55](https://github.com/msrbuilds/elementor-mcp/issues/55))

| Ability Name | Purpose |
|---|---|
| `emcp-tools/list-global-classes` | Map Class Manager `g-` IDs → human label + CSS properties (per breakpoint/state). Optional `class_ids` filter; omit for all. |

### Atomic Element Data Model (Elementor 4.0+)

Atomic elements have a different JSON structure from legacy widgets:

- **`settings`** contains content props using `$$type` wrappers: `{ "tag": { "$$type": "string", "value": "h2" } }`
- **`styles`** (sibling of settings) contains visual/layout CSS using local style classes
- **`interactions`** (sibling) stores entrance/hover/click interactions
- Style properties use CSS property names (kebab-case): `flex-direction`, `justify-content`, `gap`
- Layout props are NOT in settings — they're in `styles[class_id].variants[].props`

### Key Architecture Files (Atomic)

| File | Purpose |
|---|---|
| `includes/class-atomic-props.php` | Static helpers to wrap/unwrap $$type values |
| `includes/class-atomic-styles.php` | Builds local style classes for flex layout, spacing, colors |
| `includes/abilities/class-atomic-widget-abilities.php` | 10 atomic widget tools |
| `includes/abilities/class-atomic-layout-abilities.php` | 2 container tools + detect-version |

**Popup triggers and timing (3.24.2, local, 2026-12-25).** Elementor Pro reads one meta, `_elementor_popup_display_settings` = `{ triggers, timing }` with flat keys (`page_load` = `yes`, `page_load_delay` = 3). `set-popup-settings` wrote `_elementor_popup_triggers` / `_elementor_popup_timing`, which nothing reads, from the start until 3.24.1. `EMCP_Tools_Elementor_Popup_Settings` maps the documented input to it and checks names, types and choices against the popup document's own control stacks, so never keep a list of rules by hand. Traps: the front end compares the click count with `===`, so numbers are stored as numbers; triggers run only for a popup with display conditions; `url_contains` looks at the referrer, not at the page; over WP-CLI Elementor builds controls without their `options`, and a stored device `watch` kept a popup shut without a word, so `with_options()` builds the two stacks once more in editor mode (they already exist when a command runs) and puts Elementor's own back. A new check for sitewide templates must look at this key (`is_sitewide_elementor_template()`, `authorize_rollback_target()`, `EMCP_Tools_Find_Replace_Scope::sitewide()`); the two old keys stay there for old rows. Display conditions changed in the same call are not part of the History entry. Tests: Pro `PopupSettingsTest`; live in a browser with Elementor Pro 4.4.2: opens after the delay, on the second click, and not before its schedule.
