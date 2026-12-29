# Advanced Custom Fields

### ACF (Advanced Custom Fields) — 2 dispatcher tools / 15 operations (v3.2.1)

Read/write ACF field values on posts and options pages, discover + author field groups, and register ACF-managed Custom Post Types and taxonomies over MCP — built on the public ACF API (`acf_get_field_groups`, `acf_get_fields`, `get_field`, `update_field`, `acf_import_field_group`, `acf_update_field_group`/`acf_update_field`, plus `acf_get_acf_post_types`/`acf_get_acf_taxonomies`/`acf_import_post_type`/`acf_import_taxonomy`/`acf_get_internal_post_type`/`acf_update_internal_post_type` for CPT/tax). **Consolidated surface (v3.2.1):** to keep the MCP tool-list small, the domain registers as **2 dispatcher tools** — `emcp-tools/acf-read` and `emcp-tools/acf-write` — instead of 15 individual abilities. Each takes `{ operation, arguments }`; call with no `operation` to get the discovery catalog (op name + description). `EMCP_Tools_ACF_Abilities::operations()` is the single op map (`mode`/`run`/`perm`/`slug`/`cpt_tax`/`desc`); `dispatch()` gates each call by (1) ACF-6.1+ availability for `cpt_tax` ops, then (2) the operation's **own** capability check (`check_read_permission`/`check_fields_permission`/`check_manage_permission`) — no privilege escalation. **Read-vs-write access is gated at the tool level, not per-operation:** the two dispatchers are the toggles (`acf-read` on, `acf-write` off by default), enabled/disabled by the standard `filter_disabled_tools()` mechanism like any other tool — a disabled dispatcher never reaches `dispatch()`, and in compact mode `call-tool` refuses it. The dispatchers **only register when ACF (free or Pro) is active** (`acf_active()` gate in the registrar); both slugs are excluded from the drift guard via `EMCP_Tools_Admin::acf_tool_slugs()` (which now returns the 2 dispatcher slugs). CPT/taxonomy operations require **ACF 6.1+** (`cpt_tax_supported()`, checked in `dispatch()`/catalog and omitted from the catalog below 6.1). Pro-only field features (options pages; repeater/flexible_content/gallery/clone) degrade gracefully on free ACF (`is_pro()`). Writes resolve field **names → keys** before `update_field()`; flexible rows validated against the field's layouts. CPTs/taxonomies registered **as data** through ACF (never `register_post_type` — no executable PHP). Deliberately conservative: **no delete operations**, fields never removed, a field's `name`/`key`/`type` or a slug never changes (`immutable_slug`), code-registered (acf-json/PHP, `local`) groups refused by the `update-field-group` operation. `acf-read` enabled by default; `acf-write` ships disabled-by-default — seeded by the **v14** defaults step (`DEFAULTS_VERSION = 14`), which adds `emcp-tools/acf-write` to `emcp_tools_disabled_tools` and strips any pre-release per-operation ACF slugs (`EMCP_Tools_Admin::legacy_acf_operation_slugs()`). Admin category `wp_acf` on the new **Plugins** sub-tab, showing the two dispatcher toggles (each listing its operations). Implemented in `includes/abilities/class-acf-abilities.php`; standalone public tests in `tests/` (`vendor/bin/phpunit -c tests/phpunit.xml`, 49 tests — dispatcher routing/catalog/permission-delegation + the 15 executors), runnable without the private `pro/tests` submodule.

**Field values, field groups & options pages:**

| Ability Name | Purpose |
|---|---|
| `emcp-tools/list-acf-field-groups` | List field groups (key, title, active, field count, `local` flag); `search`/`active_only`/`post_id` filters. Read-only. |
| `emcp-tools/get-acf-field-group` | One group's location rules + recursive field tree (sub_fields, flexible layouts). The schema-discovery step before writing. Read-only. |
| `emcp-tools/list-acf-options-pages` | Registered options pages (ACF PRO; `pro:false` + empty on free). Read-only. |
| `emcp-tools/get-acf-fields` | Read formatted field values from a post (`post_id`) or options page (`options_page`); unsaved fields return null; compact image/post objects. Read-only. |
| `emcp-tools/update-acf-fields` | Write field values (repeater/flexible/gallery as nested arrays); name→key resolution; unknown fields skipped with reason; re-reads to confirm. Disabled-by-default. |
| `emcp-tools/create-acf-field-group` | Create a field group (fields + location rules), persisted via `acf_import_field_group()`. Disabled-by-default. |
| `emcp-tools/update-acf-field-group` | Edit a DB-stored group: settings, append fields, per-field setting changes by key (no deletes/renames; local groups refused). Disabled-by-default. |

**Custom Post Types & Taxonomies (ACF 6.1+):**

| Ability Name | Purpose |
|---|---|
| `emcp-tools/list-acf-post-types` | List ACF-managed CPTs (slug, title, visibility, supports, taxonomies); `search`/`active_only`. Read-only, `manage_options`. |
| `emcp-tools/get-acf-post-type` | One ACF-managed CPT's full definition by key/ID. Read-only, `manage_options`. |
| `emcp-tools/create-acf-post-type` | Register a CPT via `acf_import_post_type()` (data, no code); slug validated (≤20, not reserved/existing); labels auto-generated. Disabled-by-default. |
| `emcp-tools/update-acf-post-type` | Edit an ACF-managed CPT (labels/visibility/supports/taxonomies); slug immutable. Disabled-by-default. |
| `emcp-tools/list-acf-taxonomies` | List ACF-managed taxonomies (slug, title, hierarchy, `object_type`); `search`/`active_only`. Read-only, `manage_options`. |
| `emcp-tools/get-acf-taxonomy` | One ACF-managed taxonomy's full definition by key/ID. Read-only, `manage_options`. |
| `emcp-tools/create-acf-taxonomy` | Register a taxonomy via `acf_import_taxonomy()`; requires `object_type` (CPT slugs); slug validated (≤32). Disabled-by-default. |
| `emcp-tools/update-acf-taxonomy` | Edit an ACF-managed taxonomy (labels/hierarchy/`object_type`); slug immutable. Disabled-by-default. |
