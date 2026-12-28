# Avada integration plan

## Target

Installed Avada theme 7.16.1, Avada Builder 3.16.1 and Avada Core 5.16.1.
Divi remains deferred. Avada receives its own selector card, Tools tab and AI
Chat group. Gutenberg remains available alongside the selected builder.

## Implementation and verification

1. Discover native element maps on demand, enabled elements, field definitions,
   responsive variants, allowed post types and role-manager permissions.
2. Provide page/layout discovery, draft creation, nested shortcode trees and
   add/update/move/remove operations. Scope authoring to ordinary containers,
   rows, columns and basic content elements; expose unsupported elements as
   discovery-only. Do not author forms, executable code, global instances or
   layout conditions in the first adapter.
3. Guard saves with per-post permissions, current hashes and locks; retain prior
   revisions, preserve page status and use WordPress saves and Avada cache hooks.
   Refuse unparseable content rather than silently discard it.
4. Register writes disabled by default. Test selection, hidden tool preferences,
   malformed layouts, nesting, unknown fields, stale saves and permissions.
5. Verify a disposable draft in the frontend and native editor. Bundle an EMCP
   skill in discovery and both download formats. Record tested scope and results.

## Research

No usable Avada-specific public authoring skill found in the initial search.
Builder.io Fusion skills concern a different product. Native sources:
`fusion-builder/inc/{helpers,shortcodes,class-fusion-builder}.php`,
`inc/class-awb-role-manager.php`, `shortcodes/`, and
`inc/lib/inc/fusion-app/class-fusion-app.php`.

Official product documentation: https://avada.com/documentation/

## Implemented scope

- 14 abilities in five Avada sections: Discovery, Pages, Elements, Templates &
  Design, and Avada Core. Eight read tools enabled; six writes disabled by default.
- 15 authorable element types: basic containers/rows/columns (including nested
  columns), title, text, button, image frame, separator, icon, menu anchor, plus
  Core Portfolio, FAQ and Avada Slider. Other native types remain discovery-only.
- Core content discovery lists accessible Portfolio/FAQ items and their taxonomy
  slugs, and Slider groups. Slider embedding requires an existing group slug.
  Core display queries are restricted to published source content. Source item,
  slide, global option and layout-condition writes are not part of this adapter.
- Native option definitions initialize on demand for API requests. Composite
  controls expose their serializable attributes. Native scalar defaults preserve
  legacy column attributes; identical duplicate attributes emitted by the Live
  Builder are accepted, while conflicting duplicates are rejected.
- Saves use per-page capabilities, native role-manager checks, content hashes,
  edit/save locks, prior revisions, WordPress saves and native cache invalidation.
  A failing save hook returns a recovery revision and releases the lock.
- `emcp-avada` is included in injected skill discovery and both downloadable
  formats. This is EMCP-authored guidance; no third-party skill code is bundled.

## Validation on msrplugins.test

- 43 live checks through registered WordPress abilities: native schemas, Core
  discovery, Portfolio/FAQ rendering with disposable content, all page mutations,
  native column attributes, revisions, stale edits, invalid content, save locks,
  failing save hooks, disabled tools, role permissions and builder exclusivity.
- Browser: Avada selected; its tab shows all 14 controls across five sections,
  with Gutenberg alongside it. Native Live Builder loads the draft, accepts an
  inline heading edit and saves it. Desktop and mobile previews render; the
  small-screen heading alignment is applied. Initial fresh-theme typography
  errors stopped after the native options screen initialized the theme.
- Native controls can add unsupported elements to a page. Such mixed content is
  intentionally not editable through this first adapter; it must never be silently
  discarded. Populated Slider visual presentation has not been verified.
- Automated public suite: 232 tests / 602 assertions. Pro suite: 2,722 tests /
  10,367 assertions, six skips. Skill validation and both download formats passed.
- Disposable drafts and Core fixtures were removed after verification. Avada is
  selected on the dev site; six editing tools remain disabled by default.
- External MCP transport on the dev site was not exercised: the session's MCP
  connector targets the separate elementor-mcp.test site. Tests used the same
  registered ability execution path locally; no files were copied to that site.

## Design tokens (2026-12-27, unreleased)

`avada-get-design-system` also returns `colors` (from `AWB_Global_Colors`),
`typography_sets` (from `AWB_Global_Typography`) and `primary_color_resolved`.
Checked with the 7.16.1 theme classes and saved options, without Avada Builder
or Avada Core active. A run on a complete Avada site is still open.

## Run on a complete Avada site (2026-12-28)

Avada 7.17.3, Builder 3.17.3, Core 5.17.3, EMCP Pro 3.24.3, WordPress 7.2:

- All eight read tools answer. On a test draft, create, set tree, add, update,
  move and remove worked, a stale hash was refused, and the page with a real
  slider rendered and opened in the Live Builder.
- `list-templates` was empty for a user who had created nothing: `WP_Query` with
  several post types and `perm => editable` checks
  `edit_others_multiple_post_types`, which nobody has. Leave `perm` out and check
  `edit_post` per item (`BuilderListQueryTest` guards all builders).
- Of 42 builder pages, 13 use only supported element types and 14 do not parse
  at all. One unsupported element makes the whole page read-only. Causes of the
  parse failures include `[fusion_global id="..."]`, which has no closing tag,
  broken quotes in demo `fusion_map` attributes, and shortcodes that do not start
  with `fusion_`.
- Since the preserved elements below, all of them parse.
- Post Cards start with a column, without container and row, so validation
  refuses them even when every element is supported.

## Preserved elements (2026-12-29, unreleased)

- `EMCP_Tools_Avada_Tree::parse()` turns anything it cannot author into a `native`
  node: `{shortcode, ref}`. The original bytes stay on the server in `$source`,
  looked up by `ref` (a hash of those bytes), so a caller cannot forge or alter
  them. `validate()` allows each only as often as the page has it.
- Unchanged supported nodes keep their original tag bytes too, and only changed
  attributes and content are validated. That lets pages with old, dynamic or
  unknown attributes be edited.
- `set-page-tree` refuses a tree that drops a native node (`missing()`).
- A container, row or column with `fusion_global` is one native node.
- A closing tag is searched inside the parent only; `[fusion_global id=".."]`
  has none. Whitespace belongs to the token before it.
- Accounts without `unfiltered_html` are refused when WordPress's filter would
  change the page, because it runs over the untouched parts as well.
- Content without any Avada container, row or column is still refused.
- Checks: `AvadaPreservedElementsTest`, `scripts/e2e/avada-preserved-smoke.php`,
  and 46 real pages and templates that round-trip byte for byte; the smoke edited
  40 of them through the real save (six have no title, text or button).
- Run locally on theme 7.16.1, and on a complete site with theme 7.17.3, Builder
  3.17.3 and Core 5.17.3: 53 of 53 pages and templates read, draft copies of real
  mixed pages edited, rendered like the originals and opened in the Live Builder.
