<?php
/**
 * Curated tool metadata for the Tools admin screen.
 *
 * Internal implementation of EMCP_Tools_Admin; loaded by class-admin.php.
 * Methods retain the admin class scope for existing callbacks and callers.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Curated tool metadata for the Tools admin screen.
 */
trait EMCP_Tools_Admin_Catalog_Trait {

	/**
	 * The curated admin tool catalog: every tool grouped by category with its
	 * label, description, and badges for the Tools admin screen. This is the
	 * source of the admin-UI metadata; get_all_tools() keeps it honest against
	 * the ability registry.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array{label: string, tools: array<string, array{label: string, description: string, badges: string[]}>}> Grouped tools.
	 */
	private function get_tool_catalog(): array {
		$tools = array(
			'query'                       => array(
				'platform' => 'elementor',
				'label'    => __( 'Query & Discovery', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/list-widgets'         => array(
						'label'       => __( 'List Widgets', 'emcp-tools' ),
						'description' => __( 'Lists all available Elementor widget types and their names.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/get-widget-schema'    => array(
						'label'       => __( 'Get Widget Schema', 'emcp-tools' ),
						'description' => __( 'Returns the JSON schema for a specific widget type.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/get-page-structure'   => array(
						'label'       => __( 'Get Page Structure', 'emcp-tools' ),
						'description' => __( 'Returns the full Elementor element tree for a page.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/get-page-snapshot'    => array(
						'label'       => __( 'Get Page Snapshot', 'emcp-tools' ),
						'description' => __( 'One normalized page digest: structure, tokens-in-use, responsive overrides, content outline, SEO-lite (+ opt-in performance/a11y/seo).', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/get-element-settings' => array(
						'label'       => __( 'Get Element Settings', 'emcp-tools' ),
						'description' => __( 'Returns the settings of a specific element by ID.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/list-pages'           => array(
						'label'       => __( 'List Pages', 'emcp-tools' ),
						'description' => __( 'Lists all pages/posts that use Elementor.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/list-templates'       => array(
						'label'       => __( 'List Templates', 'emcp-tools' ),
						'description' => __( 'Lists all saved Elementor templates.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/get-global-settings'  => array(
						'label'       => __( 'Get Global Settings', 'emcp-tools' ),
						'description' => __( 'Returns global colors, typography, and theme settings.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
				),
			),
			'redirects'                   => array(
				'platform' => 'modules',
				'label'    => __( 'Redirects', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/list-redirects'    => array(
						'label'       => __( 'List Redirects', 'emcp-tools' ),
						'description' => __( 'Lists the site\'s managed 301/302 redirects (source → target, code, hits).', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/find-broken-links' => array(
						'label'       => __( 'Find Broken Links', 'emcp-tools' ),
						'description' => __( 'Scans published content for internal links to dead or already-redirected URLs. Read-only.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/create-redirect'   => array(
						'label'       => __( 'Create Redirect', 'emcp-tools' ),
						'description' => __( 'Creates a 301/302 redirect from an old path to a target URL or post. Disabled by default.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/update-redirect'   => array(
						'label'       => __( 'Update Redirect', 'emcp-tools' ),
						'description' => __( 'Updates an existing redirect by id. Disabled by default.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/delete-redirect'   => array(
						'label'       => __( 'Delete Redirect', 'emcp-tools' ),
						'description' => __( 'Deletes a redirect by id. Reversible from History. Disabled by default.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
					),
				),
			),
			'migrate'                     => array(
				'platform' => 'modules',
				'label'    => __( 'Backup & Migrate', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/create-backup'         => array(
						'label'       => __( 'Create Backup', 'emcp-tools' ),
						'description' => __( 'Creates a portable .emcp backup (full/database/files). Small backups finish in the call; larger ones continue in the background. Non-destructive.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/get-backup-status'     => array(
						'label'       => __( 'Get Backup Status', 'emcp-tools' ),
						'description' => __( 'Reports a backup status, progress and size, and moves a running backup forward on each call.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/delete-backup'         => array(
						'label'       => __( 'Delete Backup', 'emcp-tools' ),
						'description' => __( 'Permanently deletes a backup and its files, including failed and stuck ones. Requires confirm. Disabled by default.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
					),
					'emcp-tools/list-backups'          => array(
						'label'       => __( 'List Backups', 'emcp-tools' ),
						'description' => __( 'Lists this site\'s .emcp backups. Read-only.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/migrate-site'          => array(
						'label'       => __( 'Migrate Site to Live', 'emcp-tools' ),
						'description' => __( 'Pushes this whole site to a paired live target and restores it there, in the background. Destructive on the destination; requires confirm. Disabled by default.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
					),
					'emcp-tools/sync-to-live'          => array(
						'label'       => __( 'Sync to Live', 'emcp-tools' ),
						'description' => __( 'Pushes a full or selective scope (chosen tables/files) to a paired live target, in the background. Destructive for the pushed scope; requires confirm. Disabled by default.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
					),
					'emcp-tools/get-migration-status'  => array(
						'label'       => __( 'Get Migration Status', 'emcp-tools' ),
						'description' => __( 'Reports how a push from migrate-site or sync-to-live is doing until the live site has finished, moves it forward on each call, and can cancel it before the restore begins.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/list-syncable-changes' => array(
						'label'       => __( 'List Syncable Changes', 'emcp-tools' ),
						'description' => __( 'Lists pages/posts/CPTs changed locally since they were last synced to a paired live target. Read-only.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/sync-content-item'     => array(
						'label'       => __( 'Sync Content Item to Live', 'emcp-tools' ),
						'description' => __( 'Pushes one page/post/CPT (content + fields + attached media) to a paired live target, upserting it and remapping media. Overwrites only that item; requires confirm. Disabled by default.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
					),
					'emcp-tools/discard-sync-change'   => array(
						'label'       => __( 'Discard Sync Change', 'emcp-tools' ),
						'description' => __( 'Dismisses an item from the changes-to-sync list until it changes again. Local only.', 'emcp-tools' ),
						'badges'      => array(),
					),
				),
			),
			'gutenberg_blocks'            => array(
				'platform' => 'gutenberg',
				'label'    => __( 'Gutenberg Blocks', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/list-blocks'      => array(
						'label'       => __( 'List Blocks', 'emcp-tools' ),
						'description' => __( 'Lists registered block types (name, title, category).', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/get-block-schema' => array(
						'label'       => __( 'Get Block Schema', 'emcp-tools' ),
						'description' => __( 'Returns a block\'s attributes, supports, and a markup example.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/get-post-blocks'  => array(
						'label'       => __( 'Get Post Blocks', 'emcp-tools' ),
						'description' => __( 'Returns a post\'s block tree with an index path per block.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/list-patterns'    => array(
						'label'       => __( 'List Patterns', 'emcp-tools' ),
						'description' => __( 'Lists registered block patterns.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/add-block'        => array(
						'label'       => __( 'Add Block', 'emcp-tools' ),
						'description' => __( 'Inserts block markup into a post at a position.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/update-block'     => array(
						'label'       => __( 'Update Block', 'emcp-tools' ),
						'description' => __( 'Replaces the block at an index path with new markup.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/remove-block'     => array(
						'label'       => __( 'Remove Block', 'emcp-tools' ),
						'description' => __( 'Deletes the block at an index path.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
					),
					'emcp-tools/move-block'       => array(
						'label'       => __( 'Move Block', 'emcp-tools' ),
						'description' => __( 'Moves a block to a new position.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/duplicate-block'  => array(
						'label'       => __( 'Duplicate Block', 'emcp-tools' ),
						'description' => __( 'Clones the block at a path and inserts the copy after it.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/insert-pattern'   => array(
						'label'       => __( 'Insert Pattern', 'emcp-tools' ),
						'description' => __( 'Inserts a registered block pattern into a post.', 'emcp-tools' ),
						'badges'      => array(),
					),
				),
			),
			'wp_nav_menus'                => array(
				'platform' => 'wordpress',
				'label'    => __( 'Navigation Menus', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/menu-read'  => array(
						'label'       => __( 'Menu Read', 'emcp-tools' ),
						'description' => __( 'Read nav menus: list menus, get a menu\'s nested item tree, list theme locations, render a menu to HTML. Call with no operation to list read operations.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/menu-write' => array(
						'label'       => __( 'Menu Write', 'emcp-tools' ),
						'description' => __( 'Manage nav menus: create/rename/delete menus, assign theme locations, and add/update/delete/reorder items. Call with no operation to list write operations.', 'emcp-tools' ),
						'badges'      => array(),
					),
				),
			),
			'wp_content'                  => array(
				'platform' => 'wordpress',
				'label'    => __( 'WordPress Content', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/list-post-types' => array(
						'label'       => __( 'List Post Types', 'emcp-tools' ),
						'description' => __( 'Lists registered post types (posts, pages, CPTs).', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/list-taxonomies' => array(
						'label'       => __( 'List Taxonomies', 'emcp-tools' ),
						'description' => __( 'Lists taxonomies and optionally their terms.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/create-post'     => array(
						'label'       => __( 'Create Post', 'emcp-tools' ),
						'description' => __( 'Creates a post/page/CPT with content, terms, meta, featured image.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/get-post'        => array(
						'label'       => __( 'Get Post', 'emcp-tools' ),
						'description' => __( 'Returns a post\'s content, terms, meta, and featured image.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/get-page-html'   => array(
						'label'       => __( 'Get Page HTML', 'emcp-tools' ),
						'description' => __( 'Fetches chunked public front-end response HTML from this site. JavaScript is not executed.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/update-post'     => array(
						'label'       => __( 'Update Post', 'emcp-tools' ),
						'description' => __( 'Partial update of a post/page/CPT.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/list-posts'      => array(
						'label'       => __( 'List Posts', 'emcp-tools' ),
						'description' => __( 'Lists/searches posts, pages, or any CPT (compact).', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/delete-post'     => array(
						'label'       => __( 'Delete Post', 'emcp-tools' ),
						'description' => __( 'Trashes (or force-deletes) a post.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
					),
					'emcp-tools/set-post-terms'  => array(
						'label'       => __( 'Set Post Terms', 'emcp-tools' ),
						'description' => __( 'Assigns category/tag/custom terms to a post.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/list-terms'      => array(
						'label'       => __( 'List Terms', 'emcp-tools' ),
						'description' => __( 'Lists the terms of categories, tags or any custom taxonomy, with search and paging.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/get-term'        => array(
						'label'       => __( 'Get Term', 'emcp-tools' ),
						'description' => __( 'Returns one term with its meta, children and archive link.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/create-term'     => array(
						'label'       => __( 'Create Term', 'emcp-tools' ),
						'description' => __( 'Creates a category, tag or custom taxonomy term. Undo from History.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/update-term'     => array(
						'label'       => __( 'Update Term', 'emcp-tools' ),
						'description' => __( 'Renames, re-slugs or moves a term, or edits its description and meta. Undo from History.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/delete-term'     => array(
						'label'       => __( 'Delete Term', 'emcp-tools' ),
						'description' => __( 'Permanently deletes a term (confirm required). Undo from History restores it.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
					),
				),
			),
			'wp_settings'                 => array(
				'platform' => 'wordpress',
				'label'    => __( 'WordPress Settings', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/get-settings'    => array(
						'label'       => __( 'Get Settings', 'emcp-tools' ),
						'description' => __( 'Reads curated site settings (general, reading, writing, discussion, media, permalinks).', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/update-settings' => array(
						'label'       => __( 'Update Settings', 'emcp-tools' ),
						'description' => __( 'Updates curated site settings; auto-flushes rewrite rules on permalink changes.', 'emcp-tools' ),
						'badges'      => array(),
					),
				),
			),
			'performance'                 => array(
				'platform' => 'wordpress',
				'label'    => __( 'Performance & Security', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/clear-cache'          => array(
						'label'       => __( 'Clear Cache', 'emcp-tools' ),
						'description' => __( 'Clears Elementor CSS and the page caches this site uses (WP Rocket, LiteSpeed, W3 Total Cache, WP Super Cache, Kinsta and more), with a result per layer.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/analyze-performance'  => array(
						'label'       => __( 'Analyze Performance', 'emcp-tools' ),
						'description' => __( 'Audits server config, WordPress internals, and a target page; returns a scored report with recommendations.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/scan-security'        => array(
						'label'       => __( 'Scan Security', 'emcp-tools' ),
						'description' => __( 'Scans for malware heuristics, core file integrity, configuration hardening, outdated/abandoned software, and signs of an active compromise (twin-folder backdoors, cloaking, public backups); returns a scored report with recommendations.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/harden-site'          => array(
						'label'       => __( 'Harden Site', 'emcp-tools' ),
						'description' => __( 'Turns hardening toggles on or off: block XML-RPC, hide the WordPress version, block user enumeration, hide PHP errors from visitors. Undo from History. Needs confirm. Disabled by default.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/get-hardening-status' => array(
						'label'       => __( 'Get Hardening Status', 'emcp-tools' ),
						'description' => __( 'Shows the hardening toggles and checks what a visitor sees: XML-RPC, the generator tag, the users REST route, author lookups, readme.html.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/search-access-log'    => array(
						'label'       => __( 'Search Access Log', 'emcp-tools' ),
						'description' => __( 'Searches the web server access logs the site can read (plain and .gz) to find the request behind a hack. Query strings are removed from results by default.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/list-processes'       => array(
						'label'       => __( 'List Processes', 'emcp-tools' ),
						'description' => __( 'Lists processes running as the site user (Linux only) and flags suspicious ones, such as shell loops running from /tmp.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/kill-process'         => array(
						'label'       => __( 'Kill Process', 'emcp-tools' ),
						'description' => __( 'Stops one listed process (TERM or KILL, needs confirm). Cannot be undone. Disabled by default.', 'emcp-tools' ),
						'badges'      => array(),
					),
				),
			),
			'filesystem'                  => array(
				'platform' => 'wordpress',
				'danger'   => true,
				'label'    => __( 'Filesystem', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/read-file'                => array(
						'label'       => __( 'Read File', 'emcp-tools' ),
						'description' => __( 'Read a file in the WordPress install.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/list-directory'           => array(
						'label'       => __( 'List Directory', 'emcp-tools' ),
						'description' => __( 'List a directory in the WordPress install.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/search-files'             => array(
						'label'       => __( 'Search Files', 'emcp-tools' ),
						'description' => __( 'Search file contents across the install.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/write-file'               => array(
						'label'       => __( 'Write File', 'emcp-tools' ),
						'description' => __( 'Create/overwrite a file (backs up first). Disabled by default.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/edit-file'                => array(
						'label'       => __( 'Edit File', 'emcp-tools' ),
						'description' => __( 'Replace a string in a file (backs up first). Disabled by default.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/delete-file'              => array(
						'label'       => __( 'Delete File', 'emcp-tools' ),
						'description' => __( 'Delete a file (backs up; needs confirm). Disabled by default.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/list-quarantine'          => array(
						'label'       => __( 'List Quarantine', 'emcp-tools' ),
						'description' => __( 'List files and folders held in quarantine, with their manifests.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/quarantine-file'          => array(
						'label'       => __( 'Quarantine File', 'emcp-tools' ),
						'description' => __( 'Move a suspicious file or folder out of the web root (manifest kept, undoable; needs confirm). Disabled by default.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/list-fs-backups'          => array(
						'label'       => __( 'List Filesystem Backups', 'emcp-tools' ),
						'description' => __( 'List the copies the file tools keep before each change, with size and retention.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/purge-fs-backups'         => array(
						'label'       => __( 'Purge Filesystem Backups', 'emcp-tools' ),
						'description' => __( 'Delete old or named filesystem backups and report the space freed and the undos lost (needs confirm). Disabled by default.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
					),
					'emcp-tools/restore-quarantined-file' => array(
						'label'       => __( 'Restore Quarantined File', 'emcp-tools' ),
						'description' => __( 'Move a quarantined item back to its original path (needs confirm). Disabled by default.', 'emcp-tools' ),
						'badges'      => array(),
					),
				),
			),
			'database'                    => array(
				'platform' => 'wordpress',
				'danger'   => true,
				'label'    => __( 'Database', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/list-tables'    => array(
						'label'       => __( 'List Tables', 'emcp-tools' ),
						'description' => __( 'List database tables with sizes.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/describe-table' => array(
						'label'       => __( 'Describe Table', 'emcp-tools' ),
						'description' => __( 'Show a table\'s columns and keys.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/query'          => array(
						'label'       => __( 'Query (read-only)', 'emcp-tools' ),
						'description' => __( 'Run a read-only SQL query (SELECT/SHOW/etc.).', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/insert-row'     => array(
						'label'       => __( 'Insert Row', 'emcp-tools' ),
						'description' => __( 'Insert a row (parameterized). Disabled by default.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/update-rows'    => array(
						'label'       => __( 'Update Rows', 'emcp-tools' ),
						'description' => __( 'Update rows matching a WHERE. Disabled by default.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/delete-rows'    => array(
						'label'       => __( 'Delete Rows', 'emcp-tools' ),
						'description' => __( 'Delete rows matching a WHERE (confirm). Disabled by default.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/get-option'     => array(
						'label'       => __( 'Get Option', 'emcp-tools' ),
						'description' => __( 'Read one option as JSON, with the MD5 of its stored value.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/patch-option'   => array(
						'label'       => __( 'Patch Option', 'emcp-tools' ),
						'description' => __( 'Change keys inside a serialized plugin option by path, with a dry run and undo. Needs unfiltered_html. Disabled by default.', 'emcp-tools' ),
						'badges'      => array(),
					),
				),
			),
			'wpcli'                       => array(
				'platform' => 'wordpress',
				'danger'   => true,
				'label'    => __( 'WP-CLI', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/run-wp-cli'       => array(
						'label'       => __( 'Run WP-CLI Command', 'emcp-tools' ),
						'description' => __( 'Run a wp-cli command (blocklist-guarded: no eval/shell/raw-SQL/config-writes). Disabled by default.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/dispatch-wp-cli'  => array(
						'label'       => __( 'Dispatch WP-CLI Job', 'emcp-tools' ),
						'description' => __( 'Run a wp-cli command as a detached background job (long migrations / bulk tasks). Disabled by default.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/get-wp-cli-job'   => array(
						'label'       => __( 'Get WP-CLI Job', 'emcp-tools' ),
						'description' => __( 'Poll a background job\'s status, exit code, and output.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/list-wp-cli-jobs' => array(
						'label'       => __( 'List WP-CLI Jobs', 'emcp-tools' ),
						'description' => __( 'List recent WP-CLI background jobs.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
				),
			),
			'transactions'                => array(
				'platform' => 'modules',
				'label'    => __( 'Changes & Rollback', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/list-changes'    => array(
						'label'       => __( 'List Changes', 'emcp-tools' ),
						'description' => __( 'List recent AI-made changes (Elementor/filesystem/database), newest first.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/get-change'      => array(
						'label'       => __( 'Get Change', 'emcp-tools' ),
						'description' => __( 'Full detail of one change-ledger entry, including its rollback reference.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/rollback-change' => array(
						'label'       => __( 'Roll Back Change', 'emcp-tools' ),
						'description' => __( 'Undo one recorded change by id (page/file/database). Only reverts changes EMCP recorded.', 'emcp-tools' ),
						'badges'      => array(),
					),
				),
			),
			'search'                      => array(
				'platform' => 'modules',
				'label'    => __( 'Content Search', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/search-content' => array(
						'label'       => __( 'Search Content', 'emcp-tools' ),
						'description' => __( 'Search the site\'s pages, templates, widgets, and global styles to reuse existing content.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/reindex-search' => array(
						'label'       => __( 'Reindex Search', 'emcp-tools' ),
						'description' => __( 'Rebuild the content-search index (also updates on save).', 'emcp-tools' ),
						'badges'      => array(),
					),
				),
			),
			'content_mirror'              => array(
				'platform' => 'modules',
				'label'    => __( 'Content Mirror (Git)', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/export-content'       => array(
						'label'       => __( 'Export Content', 'emcp-tools' ),
						'description' => __( 'Export page/template content to git-trackable JSON files.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/restore-content'      => array(
						'label'       => __( 'Restore Content', 'emcp-tools' ),
						'description' => __( 'Restore a page/template from its mirror file (file-based undo).', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/list-content-exports' => array(
						'label'       => __( 'List Content Exports', 'emcp-tools' ),
						'description' => __( 'List the mirror files on disk.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
				),
			),
			'wp_packages'                 => array(
				'platform' => 'wordpress',
				'label'    => __( 'Plugins & Themes', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/list-plugins'      => array(
						'label'       => __( 'List Plugins', 'emcp-tools' ),
						'description' => __( 'Lists installed plugins, status, versions, and updates.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/search-plugins'    => array(
						'label'       => __( 'Search Plugins', 'emcp-tools' ),
						'description' => __( 'Searches the wordpress.org plugin directory.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/install-plugin'    => array(
						'label'       => __( 'Install Plugin', 'emcp-tools' ),
						'description' => __( 'Installs a plugin from wordpress.org by slug or from a confirmed, hash-verified Media Library ZIP.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/activate-plugin'   => array(
						'label'       => __( 'Activate Plugin', 'emcp-tools' ),
						'description' => __( 'Activates an installed plugin.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/deactivate-plugin' => array(
						'label'       => __( 'Deactivate Plugin', 'emcp-tools' ),
						'description' => __( 'Deactivates a plugin (never EMCP Tools or Elementor).', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/update-plugin'     => array(
						'label'       => __( 'Update Plugin', 'emcp-tools' ),
						'description' => __( 'Updates a plugin to the latest wordpress.org version.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/delete-plugin'     => array(
						'label'       => __( 'Delete Plugin', 'emcp-tools' ),
						'description' => __( 'Permanently deletes an inactive plugin.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
					),
					'emcp-tools/list-themes'       => array(
						'label'       => __( 'List Themes', 'emcp-tools' ),
						'description' => __( 'Lists installed themes, active status, and updates.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/search-themes'     => array(
						'label'       => __( 'Search Themes', 'emcp-tools' ),
						'description' => __( 'Searches the wordpress.org theme directory.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/install-theme'     => array(
						'label'       => __( 'Install Theme', 'emcp-tools' ),
						'description' => __( 'Installs a theme from wordpress.org by slug or from a confirmed, hash-verified Media Library ZIP.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/switch-theme'      => array(
						'label'       => __( 'Switch Theme', 'emcp-tools' ),
						'description' => __( 'Activates an installed theme.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/update-theme'      => array(
						'label'       => __( 'Update Theme', 'emcp-tools' ),
						'description' => __( 'Updates a theme to the latest wordpress.org version.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/delete-theme'      => array(
						'label'       => __( 'Delete Theme', 'emcp-tools' ),
						'description' => __( 'Permanently deletes an inactive theme.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
					),
				),
			),
			'wp_users'                    => array(
				'platform' => 'wordpress',
				'label'    => __( 'Users', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/list-users'  => array(
						'label'       => __( 'List Users', 'emcp-tools' ),
						'description' => __( 'Lists users (admin-only); filter by role/search.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/get-user'    => array(
						'label'       => __( 'Get User', 'emcp-tools' ),
						'description' => __( 'Returns one user\'s profile detail.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/create-user' => array(
						'label'       => __( 'Create User', 'emcp-tools' ),
						'description' => __( 'Creates a non-admin user; auto-password + email.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/update-user' => array(
						'label'       => __( 'Update User', 'emcp-tools' ),
						'description' => __( 'Edits a non-admin user\'s profile (no role/password; admins refused).', 'emcp-tools' ),
						'badges'      => array(),
					),
				),
			),
			'wp_sitekit'                  => array(
				'platform' => 'plugins',
				'group'    => 'other',
				'pro'      => true,
				'label'    => __( 'Site Kit', 'emcp-tools' ),
				'note'     => __( 'Site Kit by Google. Site Kit Read is local only; Search Console Read calls Google and ships off.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/sitekit-read' => array(
						'label'       => __( 'Site Kit Read', 'emcp-tools' ),
						'description' => __( 'Read native authentication, setup and module state without Google requests or credentials. Connected Google reports are not exposed by this tool.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'status', 'list-modules', 'get-module' ),
						'available'   => class_exists( 'EMCP_Tools_Sitekit_Api' ) && EMCP_Tools_Sitekit_Api::active(),
						'requires'    => array(
							'name' => 'Site Kit by Google',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/sitekit-search-console-read' => array(
						'label'       => __( 'Search Console Read', 'emcp-tools' ),
						'description' => __( 'Search performance (clicks, impressions, CTR, position) through your own Site Kit connection. Calls Google; results include search queries.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'get-setup', 'search-performance', 'compare-performance' ),
						'available'   => class_exists( 'EMCP_Tools_Sitekit_Api' ) && EMCP_Tools_Sitekit_Api::active(),
						'requires'    => array(
							'name' => 'Site Kit by Google',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_ultimate_member'          => array(
				'platform' => 'plugins',
				'group'    => 'other',
				'pro'      => true,
				'label'    => __( 'Ultimate Member', 'emcp-tools' ),
				'note'     => __( 'Native membership inspection and bounded presentation updates with undo.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/ultimate-member-read'  => array(
						'label'       => __( 'Ultimate Member Read', 'emcp-tools' ),
						'description' => __( 'Read permitted form/directory definitions, member status and stored access restrictions.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'status', 'list-forms', 'get-form', 'list-directories', 'get-directory', 'get-member-status', 'get-content-restriction' ),
						'available'   => class_exists( 'EMCP_Tools_Ultimate_Member_Api' ) && EMCP_Tools_Ultimate_Member_Api::active(),
						'requires'    => array(
							'name' => 'Ultimate Member',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/ultimate-member-write' => array(
						'label'       => __( 'Ultimate Member Write', 'emcp-tools' ),
						'description' => __( 'Change a custom form button label or directory page size with version checks and undo.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array( 'set-form-label', 'set-directory-page-size' ),
						'available'   => class_exists( 'EMCP_Tools_Ultimate_Member_Api' ) && EMCP_Tools_Ultimate_Member_Api::active(),
						'requires'    => array(
							'name' => 'Ultimate Member',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_wordfence'                => array(
				'platform' => 'plugins',
				'group'    => 'other',
				'label'    => __( 'Wordfence', 'emcp-tools' ),
				'note'     => __( 'Read-only firewall, scan and finding inspection. No firewall or scan changes.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/wordfence-read' => array(
						'label'       => __( 'Wordfence Read', 'emcp-tools' ),
						'description' => __( 'Read native status and bounded finding/block metadata with private fields redacted.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'status', 'firewall', 'scan-status', 'list-findings', 'get-finding', 'list-blocks' ),
						'available'   => class_exists( 'EMCP_Tools_Wordfence_Api' ) && EMCP_Tools_Wordfence_Api::active(),
						'requires'    => array(
							'name' => 'Wordfence',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_litespeed'                => array(
				'platform' => 'plugins',
				'group'    => 'performance',
				'label'    => __( 'LiteSpeed Cache', 'emcp-tools' ),
				'note'     => __( 'Effective cache status and confirmed page-cache purges on supported servers.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/litespeed-read'  => array(
						'label'       => __( 'LiteSpeed Cache Read', 'emcp-tools' ),
						'description' => __( 'Read cache flags, TTL and actual server support.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'status' ),
						'available'   => class_exists( 'EMCP_Tools_Litespeed_Api' ) && EMCP_Tools_Litespeed_Api::active(),
						'requires'    => array(
							'name' => 'LiteSpeed Cache',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/litespeed-write' => array(
						'label'       => __( 'LiteSpeed Cache Write', 'emcp-tools' ),
						'description' => __( 'Request a path or page-cache purge over HTTP on a supported server.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array( 'purge-path', 'purge-page-cache' ),
						'available'   => class_exists( 'EMCP_Tools_Litespeed_Api' ) && EMCP_Tools_Litespeed_Api::active(),
						'requires'    => array(
							'name' => 'LiteSpeed Cache',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_flamingo'                 => array(
				'platform' => 'plugins',
				'group'    => 'forms',
				'pro'      => false,
				'label'    => __( 'Flamingo', 'emcp-tools' ),
				'note'     => __( 'Native messages, contacts and channels with confirmed status moderation and conflict-aware undo.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/flamingo-read'  => array(
						'label'       => __( 'Flamingo Read', 'emcp-tools' ),
						'description' => __( 'Read permitted message/contact metadata and opt-in details.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'status', 'list-messages', 'get-message', 'list-contacts', 'get-contact', 'list-channels' ),
						'available'   => class_exists( 'EMCP_Tools_Flamingo_Api' ) && EMCP_Tools_Flamingo_Api::active(),
						'requires'    => array(
							'name' => 'Flamingo',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/flamingo-write' => array(
						'label'       => __( 'Flamingo Write', 'emcp-tools' ),
						'description' => __( 'Spam, unspam, trash or restore a message with a current version and confirmation.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array( 'spam', 'unspam', 'trash', 'restore' ),
						'available'   => class_exists( 'EMCP_Tools_Flamingo_Api' ) && EMCP_Tools_Flamingo_Api::active(),
						'requires'    => array(
							'name' => 'Flamingo',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_fluentsmtp'               => array(
				'platform' => 'plugins',
				'group'    => 'marketing',
				'pro'      => false,
				'label'    => __( 'FluentSMTP', 'emcp-tools' ),
				'note'     => __( 'Credential-free mailer status and explicitly confirmed native test emails with durable retry protection.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/fluentsmtp-read'  => array(
						'label'       => __( 'FluentSMTP Read', 'emcp-tools' ),
						'description' => __( 'Read redacted mailer status and test receipts.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'status', 'list-connections', 'routing', 'health', 'list-logs', 'get-log', 'test-status' ),
						'available'   => class_exists( 'EMCP_Tools_Fluentsmtp_Api' ) && EMCP_Tools_Fluentsmtp_Api::active(),
						'requires'    => array(
							'name' => 'FluentSMTP',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/fluentsmtp-write' => array(
						'label'       => __( 'FluentSMTP Write', 'emcp-tools' ),
						'description' => __( 'Send one confirmed native test email. Reusing a request ID never sends again.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array( 'send-test' ),
						'available'   => class_exists( 'EMCP_Tools_Fluentsmtp_Api' ) && EMCP_Tools_Fluentsmtp_Api::active(),
						'requires'    => array(
							'name' => 'FluentSMTP',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_mail_smtp'                => array(
				'platform' => 'plugins',
				'group'    => 'marketing',
				'label'    => __( 'WP Mail SMTP', 'emcp-tools' ),
				'note'     => __( 'Credential-free mailer status and explicitly confirmed native test emails with durable retry protection.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/wp-mail-smtp-read'  => array(
						'label'       => __( 'WP Mail SMTP Read', 'emcp-tools' ),
						'description' => __( 'Read redacted mailer status and test receipts.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'status', 'test-status' ),
						'available'   => class_exists( 'EMCP_Tools_Wp_Mail_Smtp_Api' ) && EMCP_Tools_Wp_Mail_Smtp_Api::active(),
						'requires'    => array(
							'name' => 'WP Mail SMTP',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/wp-mail-smtp-write' => array(
						'label'       => __( 'WP Mail SMTP Write', 'emcp-tools' ),
						'description' => __( 'Send one confirmed native test email. Reusing a request ID never sends again.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array( 'send-test' ),
						'available'   => class_exists( 'EMCP_Tools_Wp_Mail_Smtp_Api' ) && EMCP_Tools_Wp_Mail_Smtp_Api::active(),
						'requires'    => array(
							'name' => 'WP Mail SMTP',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_pods'                     => array(
				'platform' => 'plugins',
				'group'    => 'dynamic',
				'label'    => __( 'Pods', 'emcp-tools' ),
				'note'     => __( 'Public post-type Pods using metadata storage and scalar fields. No SQL, code, user/setting Pods or relationship writes. Creation is audited as irreversible; supported edits have History undo.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/pods-read'  => array(
						'label'       => __( 'Pods Read', 'emcp-tools' ),
						'description' => __( 'Read supported Pod schemas, fields, records and versions with native field permissions.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'status', 'list-pods', 'get-pod', 'list-fields', 'list-records', 'get-record' ),
						'available'   => class_exists( 'EMCP_Tools_Pods_Api' ) && EMCP_Tools_Pods_Api::active(),
						'requires'    => array(
							'name' => 'Pods',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/pods-write' => array(
						'label'       => __( 'Pods Write', 'emcp-tools' ),
						'description' => __( 'Create scalar-field Pods, rename their labels, create drafts and edit scalar values. Writes default off and require confirmation.', 'emcp-tools' ),
						'badges'      => array(),
						'operations'  => array( 'create-pod', 'update-pod-label', 'create-record', 'update-record' ),
						'available'   => class_exists( 'EMCP_Tools_Pods_Api' ) && EMCP_Tools_Pods_Api::active(),
						'requires'    => array(
							'name' => 'Pods',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_cptui'                    => array(
				'platform' => 'plugins',
				'group'    => 'dynamic',
				'label'    => __( 'Custom Post Type UI', 'emcp-tools' ),
				'note'     => __( 'Structured CPT UI definitions. Slugs are immutable; no code or custom capabilities. Undo of creation refuses definitions with content or dependent schemas.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/cptui-read'  => array(
						'label'       => __( 'CPT UI Read', 'emcp-tools' ),
						'description' => __( 'Read CPT UI-owned post types, taxonomies, registered public types and schema versions.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'status', 'list-post-types', 'get-post-type', 'list-taxonomies', 'get-taxonomy', 'list-registered-post-types' ),
						'available'   => class_exists( 'EMCP_Tools_Cptui_Api' ) && EMCP_Tools_Cptui_Api::active(),
						'requires'    => array(
							'name' => 'Custom Post Type UI',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/cptui-write' => array(
						'label'       => __( 'CPT UI Write', 'emcp-tools' ),
						'description' => __( 'Create post types and taxonomies; update labels and descriptions. Writes default off and require confirmation.', 'emcp-tools' ),
						'badges'      => array(),
						'operations'  => array( 'create-post-type', 'update-post-type', 'create-taxonomy', 'update-taxonomy' ),
						'available'   => class_exists( 'EMCP_Tools_Cptui_Api' ) && EMCP_Tools_Cptui_Api::active(),
						'requires'    => array(
							'name' => 'Custom Post Type UI',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_redirection'              => array(
				'platform' => 'plugins',
				'group'    => 'seo',
				'label'    => __( 'Redirection', 'emcp-tools' ),
				'note'     => __( 'Manage the Redirection plugin separately from EMCP Redirect Manager. Exact URL redirects and WordPress-module groups only. Writes default off; redirect deletion and group creation are irreversible.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/redirection-read'  => array(
						'label'       => __( 'Redirection Read', 'emcp-tools' ),
						'description' => __( 'Read redirects, groups, versions, status and redacted redirect/404 logs.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'status', 'list-redirects', 'get-redirect', 'list-groups', 'get-group', 'list-logs', 'list-404s' ),
						'available'   => class_exists( 'EMCP_Tools_Redirection_Api' ) && EMCP_Tools_Redirection_Api::active(),
						'requires'    => array(
							'name' => 'Redirection',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/redirection-write' => array(
						'label'       => __( 'Redirection Write', 'emcp-tools' ),
						'badges'      => array(),
						'description' => __( 'Create, edit, enable, disable or delete exact redirects; create or rename WordPress groups. Confirm required; existing records require a version.', 'emcp-tools' ),
						'operations'  => array( 'create-redirect', 'update-redirect', 'enable-redirect', 'disable-redirect', 'delete-redirect', 'create-group', 'rename-group' ),
						'available'   => class_exists( 'EMCP_Tools_Redirection_Api' ) && EMCP_Tools_Redirection_Api::active(),
						'requires'    => array(
							'name' => 'Redirection',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_acf'                      => array(
				'platform' => 'plugins',
				'group'    => 'dynamic',
				'label'    => __( 'ACF (Advanced Custom Fields)', 'emcp-tools' ),
				'note'     => __( 'Plugin integrations are exposed as two tools, one Read, one Write. The AI calls a tool with an operation name; each tool bundles the operations listed on its card. Toggle a tool to allow or block all of its operations at once. Post-type & taxonomy operations need ACF 6.1+.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/acf-read'  => array(
						'label'       => __( 'ACF Read', 'emcp-tools' ),
						'description' => __( 'Read Advanced Custom Fields data, field groups, field values, options pages, and (ACF 6.1+) ACF-managed post types and taxonomies.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array(
							'list-field-groups',
							'get-field-group',
							'list-options-pages',
							'get-fields',
							'list-post-types',
							'get-post-type',
							'list-taxonomies',
							'get-taxonomy',
						),
						'available'   => self::acf_available(),
						'requires'    => array(
							'name' => 'Advanced Custom Fields',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/acf-write' => array(
						'label'       => __( 'ACF Write', 'emcp-tools' ),
						'description' => __( 'Write Advanced Custom Fields data, field values, field groups, and (ACF 6.1+) ACF-managed post types and taxonomies. No delete operations; slugs and field keys are immutable.', 'emcp-tools' ),
						'badges'      => array(),
						'operations'  => array(
							'update-fields',
							'validate-fields',
							'batch-update-fields',
							'create-field-group',
							'update-field-group',
							'create-post-type',
							'update-post-type',
							'create-taxonomy',
							'update-taxonomy',
						),
						'available'   => self::acf_available(),
						'requires'    => array(
							'name' => 'Advanced Custom Fields',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_woo'                      => array(
				'platform' => 'plugins',
				'group'    => 'ecommerce',
				'pro'      => true,
				'label'    => __( 'WooCommerce', 'emcp-tools' ),
				'note'     => __( 'WooCommerce is exposed as two tools, one Read and one Write, over wc/v3. Native WooCommerce Brands add list/get/create/update operations with validated existing image attachments and no-write dry runs; unsupported third-party brand taxonomies are refused. Use the active SEO integration term tools for brand SEO. Money/irreversible operations (refunds, deletes, batch) require confirm:true. Requires WooCommerce active.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/woo-read'  => array(
						'label'       => __( 'WooCommerce Read', 'emcp-tools' ),
						'description' => __( 'Read products, native brands, variations, orders, refunds, customers, coupons, reports, settings, shipping, taxes, webhooks, and system status. Call with no operation to list all read operations.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'list-products', 'list-brands', 'get-brand', 'get-order', 'list-orders', 'list-customers', 'list-coupons', 'report-sales', 'get-settings', 'list-webhooks', 'system-status', '…' ),
						'available'   => self::woo_available(),
						'requires'    => array(
							'name' => 'WooCommerce',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/woo-write' => array(
						'label'       => __( 'WooCommerce Write', 'emcp-tools' ),
						'description' => __( 'Plan and safely upsert structured product imports by ID or exact SKU, create and update native brands, and manage WooCommerce data. Imports are hash-bound and never delete. Refunds/deletes/batch require confirm:true.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array( 'plan-product-import', 'upsert-products', 'create-product', 'create-brand', 'update-brand', 'update-order', 'create-refund', 'create-customer', 'delete-order', 'update-setting', '…' ),
						'available'   => self::woo_available(),
						'requires'    => array(
							'name' => 'WooCommerce',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_funnelkit'                => array(
				'platform' => 'plugins',
				'group'    => 'ecommerce',
				'pro'      => true,
				'label'    => __( 'FunnelKit', 'emcp-tools' ),
				'note'     => __( 'Read and build FunnelKit Funnel Builder funnels through FunnelKit\'s own controllers: funnels and steps, checkout products and fields, order bumps, upsells, opt-in and thank-you pages, A/B tests and the store checkout. Writes ship disabled; deletes need confirm, creates and updates accept dry_run, and every write is recorded in History. Requires FunnelKit Funnel Builder active; bumps, upsells and A/B tests need Funnel Builder Pro.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/funnelkit-read'  => array(
						'label'       => __( 'FunnelKit Read', 'emcp-tools' ),
						'description' => __( 'List funnels and ordered steps; read decoded funnel pages, checkout products with effective prices, checkout fieldsets, order bumps, upsells, A/B tests and analytics; export funnels as JSON.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'list-funnels', 'get-funnel', 'get-funnel-page', 'get-checkout-products', 'get-checkout-fields', 'list-order-bumps', 'get-experiment', 'export-funnels', '…' ),
						'available'   => self::funnelkit_available(),
						'requires'    => array(
							'name' => 'FunnelKit Funnel Builder',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/funnelkit-write' => array(
						'label'       => __( 'FunnelKit Write', 'emcp-tools' ),
						'description' => __( 'Create and change funnels, steps, checkout products and fields, order bumps, upsells, opt-in and thank-you pages, A/B tests and the store checkout; import templates and funnels. Deletes need confirm:true.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array( 'create-funnel', 'import-template', 'create-step', 'set-checkout-products', 'create-order-bump', 'create-offer', 'create-experiment', 'import-funnels', 'delete-funnel', '…' ),
						'available'   => self::funnelkit_available(),
						'requires'    => array(
							'name' => 'FunnelKit Funnel Builder',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_funnelkit_automations'    => array(
				'platform' => 'plugins',
				'group'    => 'ecommerce',
				'pro'      => true,
				'label'    => __( 'FunnelKit Automations', 'emcp-tools' ),
				'note'     => __( 'Read and manage FunnelKit Automations: automations and their steps, contacts (compact rows), tags, lists, fields, broadcasts, templates, form feeds, link triggers, audiences, bulk actions and allowlisted settings. Writes ship disabled; anything that deletes or sends needs confirm, and History says which writes cannot be undone. API keys, connectors and licences are never reachable. Requires FunnelKit Automations active; messaging needs Automations Pro.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/funnelkit-automations-read'  => array(
						'label'       => __( 'FunnelKit Automations Read', 'emcp-tools' ),
						'description' => __( 'Automations and stats, contacts as compact rows, tags, lists, fields, audiences, broadcasts, templates, carts, email reports and allowlisted settings.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'list-automations', 'get-automation', 'list-contacts', 'get-contact', 'list-tags', 'list-lists', 'list-broadcasts', 'list-carts', 'get-automations-settings', '…' ),
						'available'   => self::funnelkit_automations_available(),
						'requires'    => array(
							'name' => 'FunnelKit Automations',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/funnelkit-automations-write' => array(
						'label'       => __( 'FunnelKit Automations Write', 'emcp-tools' ),
						'description' => __( 'Create and change automations and steps, contacts, tags, lists, fields, broadcasts, templates, form feeds, link triggers, audiences, bulk actions and settings. Deletes and sends need confirm:true.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array( 'create-automation', 'add-step', 'toggle-automation', 'create-contact', 'assign-tags', 'create-tags', 'create-broadcast', 'send-broadcast', 'update-automations-settings', '…' ),
						'available'   => self::funnelkit_automations_available(),
						'requires'    => array(
							'name' => 'FunnelKit Automations',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_polylang'                 => array(
				'platform' => 'plugins',
				'group'    => 'multilingual',
				'pro'      => true,
				'label'    => __( 'Polylang', 'emcp-tools' ),
				'note'     => __( 'Make a site multilingual with Polylang: languages and settings, menus per language, and translations of Elementor and Gutenberg pages. create-translation copies a page into another language and links it; get-page-text and apply-page-text move its text in and out in one call each. Writes ship disabled; deleting a language and URL changes need confirm, and every other write can be undone in History. Requires Polylang (free) active.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/polylang-read'  => array(
						'label'       => __( 'Polylang Read', 'emcp-tools' ),
						'description' => __( 'Languages and settings, translation groups, posts missing a translation, the translatable text of a page as segments, and string translations.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'get-setup', 'list-translations', 'find-missing', 'get-page-text', 'list-strings' ),
						'available'   => self::polylang_available(),
						'requires'    => array(
							'name' => 'Polylang',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/polylang-write' => array(
						'label'       => __( 'Polylang Write', 'emcp-tools' ),
						'description' => __( 'Copy a page into another language and link it, write its translated text back, publish it, and manage languages, links, term translations, strings, menus and settings. delete-language and URL changes need confirm:true.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array( 'create-translation', 'apply-page-text', 'set-status', 'add-language', 'assign-language', 'link-translations', 'create-term-translation', 'update-strings', 'set-menu-location', 'update-settings', '…' ),
						'available'   => self::polylang_available(),
						'requires'    => array(
							'name' => 'Polylang',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_translatepress'           => array(
				'platform' => 'plugins',
				'group'    => 'multilingual',
				'pro'      => true,
				'label'    => __( 'TranslatePress', 'emcp-tools' ),
				'note'     => __( 'Translate a site that uses TranslatePress without its visual editor: read every string of a page in the translation language with its sentence context, write the translations back in one all-or-nothing call, translate theme and plugin strings found by search, follow progress and set up the language. Translations are saved as machine translated until reviewed, a reviewed one is never overwritten without asking, and every write except removing a language can be undone in History. Writes ship disabled. Requires TranslatePress (free) active.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/translatepress-read'  => array(
						'label'       => __( 'TranslatePress Read', 'emcp-tools' ),
						'description' => __( 'The language setup, every string of a page with its context and version, string search, gettext strings and translation progress.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'get-setup', 'get-page-strings', 'search-strings', 'get-progress' ),
						'available'   => self::translatepress_available(),
						'requires'    => array(
							'name' => 'TranslatePress',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/translatepress-write' => array(
						'label'       => __( 'TranslatePress Write', 'emcp-tools' ),
						'description' => __( 'Write and review translations of page and gettext strings, and add, update, remove or make default the translation language. remove-language and set-default-language need confirm:true.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array( 'translate-strings', 'review-strings', 'add-language', 'update-language', 'remove-language', 'set-default-language' ),
						'available'   => self::translatepress_available(),
						'requires'    => array(
							'name' => 'TranslatePress',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_tablepress'               => array(
				'platform' => 'plugins',
				'group'    => 'tables',
				'pro'      => true,
				'label'    => __( 'TablePress', 'emcp-tools' ),
				'note'     => __( 'Build and edit TablePress tables: create a table from data, change it whole or cell by cell, add and remove rows and columns, import a CSV, HTML, JSON, XLSX or ODS file from pasted data or a URL, export it, style tables with TablePress custom CSS, and put a table on an Elementor or Gutenberg page. Every change to an existing table names the version it read, so a newer change is never overwritten by accident, and every write can be undone in History. Writes ship disabled. Requires TablePress (free) active.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/tablepress-read'  => array(
						'label'       => __( 'TablePress Read', 'emcp-tools' ),
						'description' => __( 'The list of tables, a table\'s cells, options and version, exports, the rendered HTML, the pages that show a table, and the custom CSS.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'get-setup', 'list-tables', 'get-table', 'export-table', 'render-table', 'find-usage', 'get-custom-css' ),
						'available'   => self::tablepress_available(),
						'requires'    => array(
							'name' => 'TablePress',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/tablepress-write' => array(
						'label'       => __( 'TablePress Write', 'emcp-tools' ),
						'description' => __( 'Create, edit, copy, rename, delete and import tables, set the custom CSS and place a table on a page. change-table-id and delete-table need confirm:true.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array( 'create-table', 'update-table', 'edit-cells', 'insert-rows', 'delete-rows', 'insert-columns', 'delete-columns', 'copy-table', 'change-table-id', 'delete-table', 'import-table', 'update-custom-css', 'place-table' ),
						'available'   => self::tablepress_available(),
						'requires'    => array(
							'name' => 'TablePress',
							'kind' => 'plugin',
						),
					),
				),
			),
			'crocoblock_jetengine'        => array(
				'platform' => 'plugins',
				'group'    => 'crocoblock',
				'pro'      => true,
				'label'    => __( 'JetEngine', 'emcp-tools' ),
				'note'     => __( 'Read and change JetEngine\'s structure: post types, taxonomies, meta boxes, relations, queries, glossaries, options pages, listings, Custom Content Types and modules. Deletes remove definitions only; posts, terms and stored values stay. Every write can be undone in History. Writes ship disabled. Requires JetEngine 3.9.2 or a later 3.x release.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/jetengine-read'  => array(
						'label'       => __( 'JetEngine Read', 'emcp-tools' ),
						'description' => __( 'A configuration overview and every JetEngine definition with its version.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'get-config' ),
						'available'   => self::jetengine_available(),
						'requires'    => array(
							'name' => 'JetEngine',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/jetengine-write' => array(
						'label'       => __( 'JetEngine Write', 'emcp-tools' ),
						'description' => __( 'Create, update and delete JetEngine definitions, listings and modules. Deletes keep data. Destructive operations need confirm:true.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array(),
						'available'   => self::jetengine_available(),
						'requires'    => array(
							'name' => 'JetEngine',
							'kind' => 'plugin',
						),
					),
				),
			),
			'crocoblock_jetengine_data'   => array(
				'platform' => 'plugins',
				'group'    => 'crocoblock',
				'pro'      => true,
				'label'    => __( 'JetEngine data', 'emcp-tools' ),
				'note'     => __( 'Read and change JetEngine data: custom field values on posts, terms and users, options page values, relation connections and Custom Content Type items. Only the fields you send change. Every write can be undone in History. Writes ship disabled. Requires JetEngine 3.9.2 or a later 3.x release.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/jetengine-data-read'  => array(
						'label'       => __( 'JetEngine Data Read', 'emcp-tools' ),
						'description' => __( 'Field values, options page values, relation items and Custom Content Type items, each with its version.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array(),
						'available'   => self::jetengine_available(),
						'requires'    => array(
							'name' => 'JetEngine',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/jetengine-data-write' => array(
						'label'       => __( 'JetEngine Data Write', 'emcp-tools' ),
						'description' => __( 'Change field values, options page values, relation connections and Custom Content Type items. Destructive operations need confirm:true.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array(),
						'available'   => self::jetengine_available(),
						'requires'    => array(
							'name' => 'JetEngine',
							'kind' => 'plugin',
						),
					),
				),
			),
			'crocoblock_smart_filters'    => array(
				'platform' => 'plugins',
				'group'    => 'crocoblock',
				'pro'      => true,
				'label'    => __( 'JetSmartFilters', 'emcp-tools' ),
				'note'     => __( 'Read and change JetSmartFilters filters and settings, see which pages use a filter, and rebuild the filter index. Filters are trashed, never deleted. Every write except the index rebuild can be undone in History. Writes ship disabled. Requires JetSmartFilters 3.8.8 or a later 3.x release.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/jet-smart-filters-read'  => array(
						'label'       => __( 'JetSmartFilters Read', 'emcp-tools' ),
						'description' => __( 'Filters, filter types, data sources, content providers, filter usage, settings and the indexer.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array(),
						'available'   => self::smart_filters_available(),
						'requires'    => array(
							'name' => 'JetSmartFilters',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/jet-smart-filters-write' => array(
						'label'       => __( 'JetSmartFilters Write', 'emcp-tools' ),
						'description' => __( 'Create, update and trash filters, change one setting, rebuild the index. Trashing a filter in use needs confirm:true.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array(),
						'available'   => self::smart_filters_available(),
						'requires'    => array(
							'name' => 'JetSmartFilters',
							'kind' => 'plugin',
						),
					),
				),
			),
			'crocoblock_search'           => array(
				'platform' => 'plugins',
				'group'    => 'crocoblock',
				'pro'      => true,
				'label'    => __( 'JetSearch', 'emcp-tools' ),
				'note'     => __( 'Read and change JetSearch query and request settings and search suggestions. Every write can be undone in History. Writes ship disabled. Requires JetSearch 3.6.4 or a later 3.x release.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/jet-search-read'  => array(
						'label'       => __( 'JetSearch Read', 'emcp-tools' ),
						'description' => __( 'Search settings and suggestions, each with its version.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array(),
						'available'   => self::search_available(),
						'requires'    => array(
							'name' => 'JetSearch',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/jet-search-write' => array(
						'label'       => __( 'JetSearch Write', 'emcp-tools' ),
						'description' => __( 'Change one search setting; create, update and delete suggestions. Deleting needs confirm:true.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array(),
						'available'   => self::search_available(),
						'requires'    => array(
							'name' => 'JetSearch',
							'kind' => 'plugin',
						),
					),
				),
			),
			'crocoblock_theme_core'       => array(
				'platform' => 'plugins',
				'group'    => 'crocoblock',
				'pro'      => true,
				'label'    => __( 'JetThemeCore', 'emcp-tools' ),
				'note'     => __( 'Read and change JetThemeCore: theme parts, page templates with their display conditions and header, body and footer layout, and how it shares locations with Elementor Pro. Templates and parts are trashed, never deleted. Every write can be undone in History. Writes ship disabled. Requires JetThemeCore 2.3.4 or a later 2.x release.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/jet-theme-core-read'  => array(
						'label'       => __( 'JetThemeCore Read', 'emcp-tools' ),
						'description' => __( 'Parts, page templates, conditions, which template a post gets, settings.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array(),
						'available'   => self::theme_core_available(),
						'requires'    => array(
							'name' => 'JetThemeCore',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/jet-theme-core-write' => array(
						'label'       => __( 'JetThemeCore Write', 'emcp-tools' ),
						'description' => __( 'Create and trash parts; create, change and trash page templates; one setting. Trashing needs confirm:true.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array(),
						'available'   => self::theme_core_available(),
						'requires'    => array(
							'name' => 'JetThemeCore',
							'kind' => 'plugin',
						),
					),
				),
			),
			'crocoblock_popup'            => array(
				'platform' => 'plugins',
				'group'    => 'crocoblock',
				'pro'      => true,
				'label'    => __( 'JetPopup', 'emcp-tools' ),
				'note'     => __( 'Read and change JetPopup popups: settings, open triggers and display conditions, and where pages attach a popup. Popups are trashed, never deleted; every write clears the popup caches. Every write can be undone in History. Writes ship disabled. Requires JetPopup 2.2.3.4 or a later 2.x release.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/jet-popup-read'  => array(
						'label'       => __( 'JetPopup Read', 'emcp-tools' ),
						'description' => __( 'Popups, their settings, triggers, conditions and usage.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array(),
						'available'   => self::popup_available(),
						'requires'    => array(
							'name' => 'JetPopup',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/jet-popup-write' => array(
						'label'       => __( 'JetPopup Write', 'emcp-tools' ),
						'description' => __( 'Create popups, change settings and conditions, trash popups. Trashing needs confirm:true while a page uses it.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array(),
						'available'   => self::popup_available(),
						'requires'    => array(
							'name' => 'JetPopup',
							'kind' => 'plugin',
						),
					),
				),
			),
			'crocoblock_menu'             => array(
				'platform' => 'plugins',
				'group'    => 'crocoblock',
				'pro'      => true,
				'label'    => __( 'JetMenu', 'emcp-tools' ),
				'note'     => __( 'Read and change JetMenu: mega menu settings per menu location and per item, and mega content for items. Every write can be undone in History. Writes ship disabled. Requires JetMenu 3.0.7 or a later 3.x release.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/jet-menu-read'  => array(
						'label'       => __( 'JetMenu Read', 'emcp-tools' ),
						'description' => __( 'JetMenu options, location and item settings, presets.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array(),
						'available'   => self::menu_available(),
						'requires'    => array(
							'name' => 'JetMenu',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/jet-menu-write' => array(
						'label'       => __( 'JetMenu Write', 'emcp-tools' ),
						'description' => __( 'Change location and item settings; create and remove mega content.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array(),
						'available'   => self::menu_available(),
						'requires'    => array(
							'name' => 'JetMenu',
							'kind' => 'plugin',
						),
					),
				),
			),
			'crocoblock_woo_builder'      => array(
				'platform' => 'plugins',
				'group'    => 'crocoblock',
				'pro'      => true,
				'label'    => __( 'JetWooBuilder', 'emcp-tools' ),
				'note'     => __( 'Read and change JetWooBuilder templates and where they are used: the shop-wide defaults, per product and per category. Templates are trashed, never deleted. Every write can be undone in History. Writes ship disabled. Requires JetWooBuilder 2.3.7 or a later 2.x release.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/jet-woo-builder-read'  => array(
						'label'       => __( 'JetWooBuilder Read', 'emcp-tools' ),
						'description' => __( 'Templates, template types, assignments and the template a product gets.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array(),
						'available'   => self::woo_builder_available(),
						'requires'    => array(
							'name' => 'JetWooBuilder',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/jet-woo-builder-write' => array(
						'label'       => __( 'JetWooBuilder Write', 'emcp-tools' ),
						'description' => __( 'Create templates, assign them, trash unassigned templates.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array(),
						'available'   => self::woo_builder_available(),
						'requires'    => array(
							'name' => 'JetWooBuilder',
							'kind' => 'plugin',
						),
					),
				),
			),
			'crocoblock_booking'          => array(
				'platform' => 'plugins',
				'group'    => 'crocoblock',
				'pro'      => true,
				'label'    => __( 'JetBooking', 'emcp-tools' ),
				'note'     => __( 'Read and change JetBooking bookings, units and prices. Bookings paid through WooCommerce are left to checkout, no mail goes out unless asked, and bookings are cancelled, never deleted. Every write can be undone in History. Writes ship disabled. Requires JetBooking 4.1.4 or a later 4.x release.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/jet-booking-read'  => array(
						'label'       => __( 'JetBooking Read', 'emcp-tools' ),
						'description' => __( 'Settings, bookable posts, prices, units, bookings and availability.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array(),
						'available'   => self::booking_available(),
						'requires'    => array(
							'name' => 'JetBooking',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/jet-booking-write' => array(
						'label'       => __( 'JetBooking Write', 'emcp-tools' ),
						'description' => __( 'Create, change and cancel bookings; units and prices.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array(),
						'available'   => self::booking_available(),
						'requires'    => array(
							'name' => 'JetBooking',
							'kind' => 'plugin',
						),
					),
				),
			),
			'crocoblock_appointments'     => array(
				'platform' => 'plugins',
				'group'    => 'crocoblock',
				'pro'      => true,
				'label'    => __( 'JetAppointmentsBooking', 'emcp-tools' ),
				'note'     => __( 'Read and change JetAppointmentsBooking appointments and schedules. Appointments paid through WooCommerce are left to checkout, Google Calendar and Zoom are only contacted when asked, and appointments are cancelled, never deleted. Every write can be undone in History, except one that reached Google or Zoom. Writes ship disabled. Requires JetAppointmentsBooking 2.5.3 or a later 2.x release and JetEngine.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/jet-appointments-read'  => array(
						'label'       => __( 'JetAppointments Read', 'emcp-tools' ),
						'description' => __( 'Settings, services, providers, schedules, free slots and appointments.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array(),
						'available'   => self::appointments_available(),
						'requires'    => array(
							'name' => 'JetAppointmentsBooking',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/jet-appointments-write' => array(
						'label'       => __( 'JetAppointments Write', 'emcp-tools' ),
						'description' => __( 'Create, move and cancel appointments; service and provider schedules.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array(),
						'available'   => self::appointments_available(),
						'requires'    => array(
							'name' => 'JetAppointmentsBooking',
							'kind' => 'plugin',
						),
					),
				),
			),
			'crocoblock_reviews'          => array(
				'platform' => 'plugins',
				'group'    => 'crocoblock',
				'pro'      => true,
				'label'    => __( 'JetReviews', 'emcp-tools' ),
				'note'     => __( 'Read and moderate JetReviews reviews and change review types. The average rating a post shows is kept in step, and a deleted review comes back with its media files and reactions on undo. Every write can be undone in History. Writes ship disabled. Requires JetReviews 3.1.3 or a later 3.x release.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/jet-reviews-read'  => array(
						'label'       => __( 'JetReviews Read', 'emcp-tools' ),
						'description' => __( 'Settings, review types, reviews and comments.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array(),
						'available'   => self::reviews_available(),
						'requires'    => array(
							'name' => 'JetReviews',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/jet-reviews-write' => array(
						'label'       => __( 'JetReviews Write', 'emcp-tools' ),
						'description' => __( 'Approve, edit and delete reviews; change review types.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array(),
						'available'   => self::reviews_available(),
						'requires'    => array(
							'name' => 'JetReviews',
							'kind' => 'plugin',
						),
					),
				),
			),
			'crocoblock_compare_wishlist' => array(
				'platform' => 'plugins',
				'group'    => 'crocoblock',
				'pro'      => true,
				'label'    => __( 'JetCompareWishlist', 'emcp-tools' ),
				'note'     => __( 'Read and change JetCompareWishlist settings and switch its widgets on or off. Changes apply from the next page load. Every write can be undone in History. Writes ship disabled. Requires JetCompareWishlist 1.5.13 or a later 1.x release.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/jet-compare-wishlist-read' => array(
						'label'       => __( 'JetCompareWishlist Read', 'emcp-tools' ),
						'description' => __( 'Compare and wishlist settings and widgets.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array(),
						'available'   => self::compare_wishlist_available(),
						'requires'    => array(
							'name' => 'JetCompareWishlist',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/jet-compare-wishlist-write' => array(
						'label'       => __( 'JetCompareWishlist Write', 'emcp-tools' ),
						'description' => __( 'Change settings and switch widgets on or off.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array(),
						'available'   => self::compare_wishlist_available(),
						'requires'    => array(
							'name' => 'JetCompareWishlist',
							'kind' => 'plugin',
						),
					),
				),
			),
			'crocoblock_widgets'          => array(
				'platform' => 'plugins',
				'group'    => 'crocoblock',
				'pro'      => true,
				'label'    => __( 'Crocoblock widgets', 'emcp-tools' ),
				'note'     => __( 'Find the widgets, blocks and extensions of the Crocoblock widget packs (JetElements, JetTabs, JetTricks, JetBlog, JetBlocks and more) with their own controls, then place them with the Elementor and block tools. Read-only.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/jet-widgets-read' => array(
						'label'       => __( 'Crocoblock Widgets Read', 'emcp-tools' ),
						'description' => __( 'Packs, widgets, widget controls, blocks, extensions and pack settings.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array(),
						'available'   => self::jet_widgets_available(),
						'requires'    => array(
							'name' => 'a Crocoblock widget pack',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_code_snippets'            => array(
				'platform' => 'plugins',
				'group'    => 'other',
				'pro'      => true,
				'label'    => __( 'Code Snippets', 'emcp-tools' ),
				'note'     => __( 'Read and maintain the snippets kept in the Code Snippets plugin: list them, read one with its exact code, and write inactive drafts, deactivate, trash, untrash and delete. Nothing EMCP does ever activates a snippet: an administrator activates it in Code Snippets. Code is stored exactly as sent, and every write except deactivate can be undone in History. Writes ship disabled. Requires Code Snippets 4.1.1 or a later 4.x release.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/code-snippets-read'  => array(
						'label'       => __( 'Code Snippets Read', 'emcp-tools' ),
						'description' => __( 'The setup, the list of snippets and one snippet with its exact code and version.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'get-setup', 'list-snippets', 'get-snippet' ),
						'available'   => self::code_snippets_available(),
						'requires'    => array(
							'name' => 'Code Snippets',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/code-snippets-write' => array(
						'label'       => __( 'Code Snippets Write', 'emcp-tools' ),
						'description' => __( 'Create and edit inactive snippets, deactivate, trash, untrash and delete. Never activates a snippet. delete-snippet needs confirm:true.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array( 'create-snippet', 'update-snippet', 'deactivate-snippet', 'trash-snippet', 'untrash-snippet', 'delete-snippet' ),
						'available'   => self::code_snippets_available(),
						'requires'    => array(
							'name' => 'Code Snippets',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_tutor'                    => array(
				'platform' => 'plugins',
				'group'    => 'lms',
				'pro'      => true,
				'label'    => __( 'Tutor LMS', 'emcp-tools' ),
				'note'     => __( 'Build Tutor LMS courses: create a course with its details, add topics, lessons (with video and attachments) and quizzes (with questions and answers), set the order of the curriculum, publish it or move it to the trash, enrol students in free courses and read their progress. A change names only the fields it sets; everything else stays as it is. Every change to an existing course names the version it read, and every write can be undone in History; quiz work students have done is never undone. Writes ship disabled. Requires Tutor LMS (free) active.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/tutor-read'  => array(
						'label'       => __( 'Tutor LMS Read', 'emcp-tools' ),
						'description' => __( 'The list of courses, a course\'s fields and curriculum with its version, lessons, quizzes, the students of a course and one student\'s progress.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'get-setup', 'list-courses', 'get-course', 'get-lesson', 'get-quiz', 'list-enrolments', 'get-student-progress' ),
						'available'   => self::tutor_available(),
						'requires'    => array(
							'name' => 'Tutor LMS',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/tutor-write' => array(
						'label'       => __( 'Tutor LMS Write', 'emcp-tools' ),
						'description' => __( 'Create and change courses, topics, lessons and quizzes, set the curriculum order, publish or trash courses, and enrol or un-enrol students in free courses. trash-course, delete-topic, delete-lesson, delete-quiz and cancel-enrolment need confirm:true.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array( 'create-course', 'update-course', 'set-course-status', 'trash-course', 'create-topic', 'update-topic', 'delete-topic', 'create-lesson', 'update-lesson', 'delete-lesson', 'save-quiz', 'delete-quiz', 'reorder-contents', 'enrol-student', 'cancel-enrolment' ),
						'available'   => self::tutor_available(),
						'requires'    => array(
							'name' => 'Tutor LMS',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_lifterlms'                => array(
				'platform' => 'plugins',
				'group'    => 'lms',
				'pro'      => true,
				'label'    => __( 'LifterLMS', 'emcp-tools' ),
				'note'     => __( 'Build LifterLMS courses: create a course with its details, add sections, lessons and quizzes (with questions and choices), set the order of the curriculum, publish it or move it to the trash, give courses and memberships access plans, create memberships, enrol students and read their progress. A change names only the fields it sets; everything else stays as it is. Every change to an existing course or membership names the version it read, and every write can be undone in History; students\' work is never undone. Writes ship disabled. Requires LifterLMS 10.1 or later active.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/lifterlms-read'  => array(
						'label'       => __( 'LifterLMS Read', 'emcp-tools' ),
						'description' => __( 'The list of courses, a course\'s fields, curriculum and access plans with its version, lessons, quizzes, memberships, the students of a course or membership and one student\'s progress.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'get-setup', 'list-courses', 'get-course', 'get-lesson', 'get-quiz', 'list-memberships', 'get-membership', 'list-access-plans', 'list-enrolments', 'get-student-progress' ),
						'available'   => self::lifterlms_available(),
						'requires'    => array(
							'name' => 'LifterLMS',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/lifterlms-write' => array(
						'label'       => __( 'LifterLMS Write', 'emcp-tools' ),
						'description' => __( 'Create and change courses, sections, lessons and quizzes, set the curriculum order, publish or trash courses, manage access plans and memberships, and enrol or un-enrol students. Trashing, delete-section, delete-access-plan and cancel-enrolment need confirm:true.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array( 'create-course', 'update-course', 'set-course-status', 'trash-course', 'create-section', 'update-section', 'delete-section', 'create-lesson', 'update-lesson', 'trash-lesson', 'reorder-curriculum', 'save-quiz', 'trash-quiz', 'save-access-plan', 'delete-access-plan', 'create-membership', 'update-membership', 'trash-membership', 'enrol-student', 'cancel-enrolment' ),
						'available'   => self::lifterlms_available(),
						'requires'    => array(
							'name' => 'LifterLMS',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_tec'                      => array(
				'platform' => 'plugins',
				'group'    => 'events',
				'pro'      => true,
				'label'    => __( 'The Events Calendar', 'emcp-tools' ),
				'note'     => __( 'Build The Events Calendar events: create events with their date, time zone, venue, organizers, categories and tags, publish them, mark them cancelled or postponed, move them to the trash, and create and change venues, organizers and event categories. A change names only the fields it sets; everything else stays as it is, and the calendar\'s own tables are checked after every write. Every change to an existing object names the version it read, and every write can be undone in History. Writes ship disabled. Requires The Events Calendar 6.x active.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/events-calendar-read'  => array(
						'label'       => __( 'The Events Calendar Read', 'emcp-tools' ),
						'description' => __( 'Events by date range, status, category, venue, organizer or search, one event with its venue, organizers, categories, tags, status and version, venues, organizers and event categories.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'get-setup', 'list-events', 'get-event', 'list-venues', 'get-venue', 'list-organizers', 'get-organizer', 'list-categories' ),
						'available'   => self::tec_available(),
						'requires'    => array(
							'name' => 'The Events Calendar',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/events-calendar-write' => array(
						'label'       => __( 'The Events Calendar Write', 'emcp-tools' ),
						'description' => __( 'Create and change events, venues, organizers and event categories, publish events, mark them cancelled or postponed, and move events, venues and organizers to the trash. Trashing needs confirm:true.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array( 'create-event', 'update-event', 'set-event-status', 'trash-event', 'create-venue', 'update-venue', 'trash-venue', 'create-organizer', 'update-organizer', 'trash-organizer', 'create-category', 'update-category' ),
						'available'   => self::tec_available(),
						'requires'    => array(
							'name' => 'The Events Calendar',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_amelia'                   => array(
				'platform' => 'plugins',
				'group'    => 'events',
				'pro'      => true,
				'label'    => __( 'Amelia', 'emcp-tools' ),
				'note'     => __( 'Run Amelia service categories, services, employees and schedules, customers, appointments and events through its native controllers, with verified writes and History undo. Supports Lite 2.4 to 2.x and Pro 9.9.1 or later, including group capacity, buffers, deposits and event tags. Pro preserves service extras, galleries and calculated package prices. Writes with remote integration effects, linked WordPress users, package bookings, resources or ticketed events are refused. Undo rechecks dependencies and availability; force does not bypass safety checks. Writes ship disabled.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/amelia-read'  => array(
						'label'       => __( 'Amelia Read', 'emcp-tools' ),
						'description' => __( 'The setup, categories, services, employees with their week, customers, appointments by date, free time slots, events and their attendees, each with its version.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'get-setup', 'list-categories', 'list-services', 'get-service', 'list-employees', 'get-employee', 'list-customers', 'get-customer', 'list-appointments', 'get-appointment', 'get-availability', 'list-events', 'get-event', 'list-event-bookings', 'list-notifications', 'get-notification' ),
						'available'   => self::amelia_available(),
						'requires'    => array(
							'name' => 'Amelia',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/amelia-write' => array(
						'label'       => __( 'Amelia Write', 'emcp-tools' ),
						'description' => __( 'Create and change categories, services, employees, working hours, days off and customers, book, reschedule and change the status of appointments and bookings, create, open and cancel events and book attendees. Deletes need confirm:true.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array( 'create-category', 'update-category', 'delete-category', 'create-service', 'update-service', 'set-service-status', 'delete-service', 'create-employee', 'update-employee', 'set-employee-status', 'set-working-hours', 'set-days-off', 'delete-employee', 'create-customer', 'update-customer', 'delete-customer', 'create-appointment', 'reschedule-appointment', 'set-appointment-status', 'update-appointment', 'set-booking-status', 'create-event', 'update-event', 'set-event-status', 'add-event-booking', 'update-notification' ),
						'available'   => self::amelia_available(),
						'requires'    => array(
							'name' => 'Amelia',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_fluentcrm'                => array(
				'platform' => 'plugins',
				'group'    => 'marketing',
				'pro'      => true,
				'label'    => __( 'FluentCRM', 'emcp-tools' ),
				'note'     => __( 'Run FluentCRM: contacts and their custom fields, tags, lists and notes, imports and bulk tagging, email templates and campaigns, test sends, schedules, and automations. Writes go through FluentCRM\'s own abilities and REST API, change only the fields they name and are read back; no automation runs unless the call asks for it, nothing is emailed without confirm, and a schedule must name the recipient count it expects. Erasing a contact removes it from History too. Every change to an existing object names the version it read, and most writes can be undone in History. Writes ship disabled. Requires FluentCRM 3.x active, with its AI access (FluentCRM > Settings > MCP) on.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/fluentcrm-read'  => array(
						'label'       => __( 'FluentCRM Read', 'emcp-tools' ),
						'description' => __( 'The setup, contacts with filters, tags, lists, custom fields, campaigns, templates, email previews and automations with their contacts, each with its version.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'get-setup', 'list-contacts', 'get-contact-filter-schema', 'get-contact', 'list-tags', 'list-lists', 'list-custom-fields', 'list-campaigns', 'get-campaign', 'list-templates', 'get-template', 'preview-email', 'list-automations', 'get-automation', 'list-automation-contacts' ),
						'available'   => self::fluentcrm_available(),
						'requires'    => array(
							'name' => 'FluentCRM',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/fluentcrm-write' => array(
						'label'       => __( 'FluentCRM Write', 'emcp-tools' ),
						'description' => __( 'Create, change and erase contacts, import and tag them in batches, manage tags, lists, custom fields and notes, write templates and campaigns, send tests, schedule, pause and resume campaigns, publish automations and move contacts in them. Erasing, merging, sending and publishing need confirm:true.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array( 'create-contact', 'update-contact', 'delete-contact', 'import-contacts', 'tag-contacts', 'create-tag', 'update-tag', 'delete-tag', 'merge-tags', 'create-list', 'update-list', 'delete-list', 'merge-lists', 'add-custom-field', 'update-custom-field', 'add-note', 'update-note', 'delete-note', 'create-campaign', 'update-campaign', 'schedule-campaign', 'unschedule-campaign', 'pause-campaign', 'resume-campaign', 'duplicate-campaign', 'delete-campaign', 'send-test-email', 'send-email-to-contact', 'create-template', 'update-template', 'delete-template', 'set-automation-status', 'set-contact-automation' ),
						'available'   => self::fluentcrm_available(),
						'requires'    => array(
							'name' => 'FluentCRM',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_mailpoet'                 => array(
				'platform' => 'plugins',
				'group'    => 'marketing',
				'pro'      => true,
				'label'    => __( 'MailPoet', 'emcp-tools' ),
				'note'     => __( 'Run MailPoet: subscribers with their lists, tags and custom fields, imports and bulk tagging, the list, tag and custom field registries, newsletters in the block email editor, test sends to yourself, sending, schedules, pauses and automation status. Writes go through MailPoet\'s own code, change only the fields they name, never rewrite its consent record, and are read back; no automation or welcome email runs unless the call asks for it, nothing is emailed without confirm, and a send must name the recipient count it expects. Erasing a subscriber removes them from History too. Every change to an existing object names the version it read, and most writes can be undone in History. Writes ship disabled. Requires MailPoet 5.x active.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/mailpoet-read'  => array(
						'label'       => __( 'MailPoet Read', 'emcp-tools' ),
						'description' => __( 'The setup, subscribers with filters, lists, tags, custom fields, newsletters with content and statistics, the live recipient count of a send, automations and forms, each with its version.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'get-setup', 'list-subscribers', 'get-subscriber', 'list-lists', 'list-tags', 'list-custom-fields', 'list-newsletters', 'get-newsletter', 'get-recipient-count', 'list-automations', 'get-automation', 'list-forms' ),
						'available'   => self::mailpoet_available(),
						'requires'    => array(
							'name' => 'MailPoet',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/mailpoet-write' => array(
						'label'       => __( 'MailPoet Write', 'emcp-tools' ),
						'description' => __( 'Add, change, unsubscribe and erase subscribers, import and tag them in batches, manage lists, tags and custom fields, write newsletters, send tests to yourself, send, schedule, unschedule, pause and resume newsletters, and switch automations on or off. Erasing, deleting, sending and activating need confirm:true.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array( 'create-subscriber', 'update-subscriber', 'set-subscriber-status', 'send-confirmation-email', 'delete-subscriber', 'import-subscribers', 'tag-subscribers', 'create-list', 'update-list', 'delete-list', 'create-tag', 'update-tag', 'delete-tag', 'add-custom-field', 'update-custom-field', 'create-newsletter', 'update-newsletter', 'duplicate-newsletter', 'delete-newsletter', 'send-test-email', 'send-newsletter', 'unschedule-newsletter', 'pause-newsletter', 'resume-newsletter', 'set-automation-status' ),
						'available'   => self::mailpoet_available(),
						'requires'    => array(
							'name' => 'MailPoet',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_metabox'                  => array(
				'platform' => 'plugins',
				'group'    => 'dynamic',
				'label'    => __( 'Meta Box', 'emcp-tools' ),
				'note'     => __( 'Plugin integrations are exposed as two tools, one Read, one Write. The AI calls a tool with an operation name; each tool bundles the operations listed on its card. Toggle a tool to allow or block all of its operations at once.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/metabox-read'  => array(
						'label'       => __( 'Meta Box Read', 'emcp-tools' ),
						'description' => __( 'Read Meta Box data, field groups, field definitions, and field values for posts and other supported object types.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array(
							'list-field-groups',
							'get-field-group',
							'get-fields',
						),
						'available'   => self::metabox_available(),
						'requires'    => array(
							'name' => 'Meta Box',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/metabox-write' => array(
						'label'       => __( 'Meta Box Write', 'emcp-tools' ),
						'description' => __( 'Write Meta Box field values. No delete operations; unknown fields are skipped, not created.', 'emcp-tools' ),
						'badges'      => array(),
						'operations'  => array(
							'update-fields',
						),
						'available'   => self::metabox_available(),
						'requires'    => array(
							'name' => 'Meta Box',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_ea'                       => array(
				'platform' => 'plugins',
				'group'    => 'addons',
				'pro'      => true,
				'label'    => __( 'Essential Addons for Elementor', 'emcp-tools' ),
				'note'     => __( 'Discovery for the Essential Addons widget pack. Its widgets are placed with the standard Add Free Widget tool, so this adds no widget-adding tool of its own, just the catalog and a readable schema (an addon widget can carry 400+ controls).', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/essential-addons-read' => array(
						'label'       => __( 'Essential Addons Read', 'emcp-tools' ),
						'description' => __( 'List Essential Addons widgets registered on this site and inspect a widget\'s content controls.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'list-widgets', 'get-widget-schema' ),
						'available'   => self::essential_addons_available(),
						'requires'    => array(
							'name' => 'Essential Addons for Elementor',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_premium'                  => array(
				'platform' => 'plugins',
				'group'    => 'addons',
				'pro'      => true,
				'label'    => __( 'Premium Addons for Elementor', 'emcp-tools' ),
				'note'     => __( 'Discovery for the Premium Addons widget pack. As with Essential Addons, widgets are placed with the standard Add Free Widget tool; this supplies the catalog and a curated schema.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/premium-addons-read' => array(
						'label'       => __( 'Premium Addons Read', 'emcp-tools' ),
						'description' => __( 'List Premium Addons widgets registered on this site and inspect a widget\'s content controls.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'list-widgets', 'get-widget-schema' ),
						'available'   => self::premium_addons_available(),
						'requires'    => array(
							'name' => 'Premium Addons for Elementor',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_uae'                      => array(
				'platform' => 'plugins',
				'group'    => 'addons',
				'pro'      => true,
				'label'    => __( 'Ultimate Addons for Elementor', 'emcp-tools' ),
				'note'     => __( 'Ultimate Addons for Elementor (UAE, formerly Header Footer Elementor) exposed as two tools, one Read, one Write. UAE is both a widget pack and a template plugin: reads discover its widgets and list header/footer templates with their display conditions; writes create, update, retarget and delete templates. Widgets are placed, and template content built, with the normal Elementor tools. Delete requires confirm:true.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/uae-read'  => array(
						'label'       => __( 'Ultimate Addons for Elementor Read', 'emcp-tools' ),
						'description' => self::uae_templates_available()
							? __( 'Discover UAE widgets, and list its header/footer/block templates with their type, status and display conditions.', 'emcp-tools' )
							: __( 'Discover the UAE widgets registered on this site and inspect the content controls of a widget.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => self::uae_templates_available()
							? array( 'list-widgets', 'get-widget-schema', 'list-templates', 'get-template' )
							: array( 'list-widgets', 'get-widget-schema' ),
						'available'   => self::uae_available(),
						'requires'    => array(
							'name' => 'Ultimate Addons for Elementor',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/uae-write' => array(
						'label'            => __( 'Ultimate Addons for Elementor Write', 'emcp-tools' ),
						'description'      => __( 'Create, update, retarget and delete UAE templates. These render site-wide, so this tool is off by default and delete needs confirmation.', 'emcp-tools' ),
						'badges'           => array( 'destructive' ),
						'operations'       => array( 'create-template', 'update-template', 'set-display-conditions', 'delete-template' ),
						'available'        => self::uae_templates_available(),
						// Recorded even though the note below is written by hand:
						// the badge needs the name, and without it this card was
						// the one unavailable tool on the screen with no badge.
						'requires'         => array(
							'name' => 'Ultimate Addons for Elementor',
							'kind' => 'plugin',
						),
						'unavailable_note' => self::uae_pro_available()
							? __( 'UAE templates come from the free Ultimate Addons for Elementor plugin. UAE Pro on its own supplies widgets, which the Read tool already covers.', 'emcp-tools' )
							: __( 'Install & activate Ultimate Addons for Elementor to enable this tool.', 'emcp-tools' ),
					),
				),
			),
			'wp_cf7'                      => array(
				'platform' => 'plugins',
				'group'    => 'forms',
				'label'    => __( 'Contact Form 7', 'emcp-tools' ),
				'note'     => __( 'Contact Form 7 exposed as two tools, one Read, one Write. Reads list forms, fields, mail templates and messages; writes update mail, messages, and settings. CF7 stores no submissions, so there are no entry operations.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/cf7-read'  => array(
						'label'       => __( 'Contact Form 7 Read', 'emcp-tools' ),
						'description' => __( 'Read CF7 forms, fields, mail templates, messages, and settings.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'list-forms', 'get-form', 'list-notifications', 'get-settings' ),
						'available'   => self::cf7_available(),
						'requires'    => array(
							'name' => 'Contact Form 7',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/cf7-write' => array(
						'label'       => __( 'Contact Form 7 Write', 'emcp-tools' ),
						'description' => __( 'Update CF7 mail templates, messages, and additional settings.', 'emcp-tools' ),
						'badges'      => array(),
						'operations'  => array( 'update-notification', 'update-messages', 'update-form-settings' ),
						'available'   => self::cf7_available(),
						'requires'    => array(
							'name' => 'Contact Form 7',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_wpforms'                  => array(
				'platform' => 'plugins',
				'group'    => 'forms',
				'pro'      => false,
				'label'    => __( 'WPForms', 'emcp-tools' ),
				'note'     => __( 'WPForms exposed as two tools, one Read, one Write. Reads cover forms, fields, notifications, and entries (entries require WPForms Pro); writes update settings/notifications and manage entries. Requires WPForms active.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/wpforms-read'  => array(
						'label'       => __( 'WPForms Read', 'emcp-tools' ),
						'description' => __( 'Read WPForms forms, fields, notifications, and entries (entries require WPForms Pro).', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'list-forms', 'get-form', 'list-notifications', 'list-entries', 'get-entry', 'get-settings' ),
						'available'   => self::wpforms_available(),
						'requires'    => array(
							'name' => 'WPForms',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/wpforms-write' => array(
						'label'       => __( 'WPForms Write', 'emcp-tools' ),
						'description' => __( 'Update WPForms notifications, set entry status, and delete entries (confirm:true). Entry operations require WPForms Pro.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array( 'update-notification', 'update-entry-status', 'delete-entry' ),
						'available'   => self::wpforms_available(),
						'requires'    => array(
							'name' => 'WPForms',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_gravityforms'             => array(
				'platform' => 'plugins',
				'group'    => 'forms',
				'pro'      => true,
				'label'    => __( 'Gravity Forms', 'emcp-tools' ),
				'note'     => __( 'Gravity Forms exposed as two tools, one Read, one Write, over the GFAPI. Reads cover forms, fields, notifications, and entries; writes set entry status and delete entries. Requires Gravity Forms active.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/gravityforms-read'  => array(
						'label'       => __( 'Gravity Forms Read', 'emcp-tools' ),
						'description' => __( 'Read Gravity Forms forms, fields, notifications, and entries.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'list-forms', 'get-form', 'list-notifications', 'list-entries', 'get-entry', 'get-settings' ),
						'available'   => self::gravityforms_available(),
						'requires'    => array(
							'name' => 'Gravity Forms',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/gravityforms-write' => array(
						'label'       => __( 'Gravity Forms Write', 'emcp-tools' ),
						'description' => __( 'Set Gravity Forms entry status (active/spam/trash) and delete entries (confirm:true).', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array( 'update-entry-status', 'delete-entry' ),
						'available'   => self::gravityforms_available(),
						'requires'    => array(
							'name' => 'Gravity Forms',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_fluentforms'              => array(
				'platform' => 'plugins',
				'group'    => 'forms',
				'pro'      => true,
				'label'    => __( 'Fluent Forms', 'emcp-tools' ),
				'note'     => __( 'Fluent Forms exposed as two tools, one Read, one Write. Reads cover forms, fields, and submissions; writes set submission status and delete submissions. Requires Fluent Forms active.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/fluentforms-read'  => array(
						'label'       => __( 'Fluent Forms Read', 'emcp-tools' ),
						'description' => __( 'Read Fluent Forms forms, fields, and submissions.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'list-forms', 'get-form', 'list-entries', 'get-entry' ),
						'available'   => self::fluentforms_available(),
						'requires'    => array(
							'name' => 'Fluent Forms',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/fluentforms-write' => array(
						'label'       => __( 'Fluent Forms Write', 'emcp-tools' ),
						'description' => __( 'Set Fluent Forms submission status and delete submissions (confirm:true).', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array( 'update-entry-status', 'delete-entry' ),
						'available'   => self::fluentforms_available(),
						'requires'    => array(
							'name' => 'Fluent Forms',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_ninjaforms'               => array(
				'platform' => 'plugins',
				'group'    => 'forms',
				'pro'      => true,
				'label'    => __( 'Ninja Forms', 'emcp-tools' ),
				'note'     => __( 'Ninja Forms exposed as two tools, one Read, one Write. Reads cover forms, fields, and submissions; writes delete submissions. Requires Ninja Forms active.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/ninjaforms-read'  => array(
						'label'       => __( 'Ninja Forms Read', 'emcp-tools' ),
						'description' => __( 'Read Ninja Forms forms, fields, and submissions.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'list-forms', 'get-form', 'list-entries', 'get-entry' ),
						'available'   => self::ninjaforms_available(),
						'requires'    => array(
							'name' => 'Ninja Forms',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/ninjaforms-write' => array(
						'label'       => __( 'Ninja Forms Write', 'emcp-tools' ),
						'description' => __( 'Delete Ninja Forms submissions (confirm:true).', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array( 'delete-entry' ),
						'available'   => self::ninjaforms_available(),
						'requires'    => array(
							'name' => 'Ninja Forms',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_formidable'               => array(
				'platform' => 'plugins',
				'group'    => 'forms',
				'pro'      => true,
				'label'    => __( 'Formidable Forms', 'emcp-tools' ),
				'note'     => __( 'Formidable Forms exposed as two tools, one Read, one Write. Reads cover forms, fields, notifications, and entries; writes update notifications and delete entries. Requires Formidable Forms active.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/formidable-read'  => array(
						'label'       => __( 'Formidable Forms Read', 'emcp-tools' ),
						'description' => __( 'Read Formidable forms, fields, notifications, and entries.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'list-forms', 'get-form', 'list-notifications', 'list-entries', 'get-entry' ),
						'available'   => self::formidable_available(),
						'requires'    => array(
							'name' => 'Formidable Forms',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/formidable-write' => array(
						'label'       => __( 'Formidable Forms Write', 'emcp-tools' ),
						'description' => __( 'Delete Formidable entries (confirm:true).', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array( 'delete-entry' ),
						'available'   => self::formidable_available(),
						'requires'    => array(
							'name' => 'Formidable Forms',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_metform'                  => array(
				'platform' => 'plugins',
				'group'    => 'forms',
				'pro'      => true,
				'label'    => __( 'MetForm', 'emcp-tools' ),
				'note'     => __( 'MetForm exposed as two tools, one Read, one Write. Reads cover forms, fields, and entries; writes delete entries. Requires MetForm (and Elementor) active.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/metform-read'  => array(
						'label'       => __( 'MetForm Read', 'emcp-tools' ),
						'description' => __( 'Read MetForm forms, fields, and entries.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'list-forms', 'get-form', 'list-entries', 'get-entry' ),
						'available'   => self::metform_available(),
						'requires'    => array(
							'name' => 'MetForm',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/metform-write' => array(
						'label'       => __( 'MetForm Write', 'emcp-tools' ),
						'description' => __( 'Delete MetForm entries (confirm:true).', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array( 'delete-entry' ),
						'available'   => self::metform_available(),
						'requires'    => array(
							'name' => 'MetForm',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_sureforms'                => array(
				'platform' => 'plugins',
				'group'    => 'forms',
				'pro'      => true,
				'label'    => __( 'SureForms', 'emcp-tools' ),
				'note'     => __( 'SureForms exposed as two tools, one Read, one Write. Reads cover forms, fields, and entries; writes set entry status and delete entries. Requires SureForms active.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/sureforms-read'  => array(
						'label'       => __( 'SureForms Read', 'emcp-tools' ),
						'description' => __( 'Read SureForms forms, fields, and entries.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'list-forms', 'get-form', 'list-entries', 'get-entry' ),
						'available'   => self::sureforms_available(),
						'requires'    => array(
							'name' => 'SureForms',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/sureforms-write' => array(
						'label'       => __( 'SureForms Write', 'emcp-tools' ),
						'description' => __( 'Set SureForms entry status and delete entries (confirm:true).', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array( 'update-entry-status', 'delete-entry' ),
						'available'   => self::sureforms_available(),
						'requires'    => array(
							'name' => 'SureForms',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_forminator'               => array(
				'platform' => 'plugins',
				'group'    => 'forms',
				'pro'      => true,
				'label'    => __( 'Forminator', 'emcp-tools' ),
				'note'     => __( 'Forminator exposed as two tools, one Read, one Write. Reads cover forms (id, name, shortcode, fields) and submissions; writes delete a submission. Requires Forminator active.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/forminator-read'  => array(
						'label'       => __( 'Forminator Read', 'emcp-tools' ),
						'description' => __( 'Read Forminator forms, fields, shortcodes, and submissions.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'list-forms', 'get-form', 'list-entries', 'get-entry' ),
						'available'   => self::forminator_available(),
						'requires'    => array(
							'name' => 'Forminator',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/forminator-write' => array(
						'label'       => __( 'Forminator Write', 'emcp-tools' ),
						'description' => __( 'Delete a Forminator submission (confirm:true).', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
						'operations'  => array( 'delete-entry' ),
						'available'   => self::forminator_available(),
						'requires'    => array(
							'name' => 'Forminator',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_slimseo'                  => array(
				'platform' => 'plugins',
				'group'    => 'seo',
				'label'    => __( 'Slim SEO', 'emcp-tools' ),
				'note'     => __( 'Slim SEO exposed as two tools, one Read, one Write. Read and write the SEO metadata (title, description, canonical, robots, social) Slim SEO stores for posts and terms, plus its site settings.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/slimseo-read'  => array(
						'label'       => __( 'Slim SEO Read', 'emcp-tools' ),
						'description' => __( 'Read Slim SEO post/term SEO metadata and site settings.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'get-post-seo', 'get-term-seo', 'get-settings' ),
						'available'   => self::slimseo_available(),
						'requires'    => array(
							'name' => 'Slim SEO',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/slimseo-write' => array(
						'label'       => __( 'Slim SEO Write', 'emcp-tools' ),
						'description' => __( 'Update Slim SEO post/term SEO metadata.', 'emcp-tools' ),
						'badges'      => array(),
						'operations'  => array( 'update-post-seo', 'update-term-seo' ),
						'available'   => self::slimseo_available(),
						'requires'    => array(
							'name' => 'Slim SEO',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_visibility'               => array(
				'platform' => 'plugins',
				'group'    => 'seo',
				'label'    => __( 'Visibility', 'emcp-tools' ),
				'note'     => __( 'Visibility (native-aeo-pack) exposed as two tools, one Read, one Write. Read and write the per-post SEO metadata it stores: title, description, canonical, robots flags, Open Graph fields, sitemap exclusion and the Schema.org type override. Community contribution (#141).', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/visibility-read'  => array(
						'label'       => __( 'Visibility Read', 'emcp-tools' ),
						'description' => __( 'Read Visibility post SEO metadata.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'get-post-seo' ),
						'available'   => self::visibility_available(),
						'requires'    => array(
							'name' => 'Visibility',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/visibility-write' => array(
						'label'       => __( 'Visibility Write', 'emcp-tools' ),
						'description' => __( 'Update Visibility post SEO metadata.', 'emcp-tools' ),
						'badges'      => array(),
						'operations'  => array( 'update-post-seo' ),
						'available'   => self::visibility_available(),
						'requires'    => array(
							'name' => 'Visibility',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_yoast'                    => array(
				'platform' => 'plugins',
				'group'    => 'seo',
				'pro'      => false,
				'label'    => __( 'Yoast SEO', 'emcp-tools' ),
				'note'     => __( 'Yoast SEO exposed as two tools, one Read, one Write. Read and write the SEO metadata (title, description, canonical, robots, social, focus keyword) Yoast stores for posts and terms, plus site settings.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/yoast-read'  => array(
						'label'       => __( 'Yoast SEO Read', 'emcp-tools' ),
						'description' => __( 'Read Yoast post/term SEO metadata and site settings.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'get-post-seo', 'get-term-seo', 'get-settings' ),
						'available'   => self::yoast_available(),
						'requires'    => array(
							'name' => 'Yoast SEO',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/yoast-write' => array(
						'label'       => __( 'Yoast SEO Write', 'emcp-tools' ),
						'description' => __( 'Update Yoast post/term SEO metadata.', 'emcp-tools' ),
						'badges'      => array(),
						'operations'  => array( 'update-post-seo', 'update-term-seo' ),
						'available'   => self::yoast_available(),
						'requires'    => array(
							'name' => 'Yoast SEO',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_rankmath'                 => array(
				'platform' => 'plugins',
				'group'    => 'seo',
				'pro'      => true,
				'label'    => __( 'Rank Math', 'emcp-tools' ),
				'note'     => __( 'Rank Math exposed as two tools, one Read, one Write. Read/write post & term SEO metadata and site settings; also read schema (structured data), manage redirects (needs the Redirections module) and set robots defaults per post type.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/rankmath-read'  => array(
						'label'       => __( 'Rank Math Read', 'emcp-tools' ),
						'description' => __( 'Read Rank Math post/term SEO metadata, schema, site settings, redirects and robots defaults per post type.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'get-post-seo', 'get-term-seo', 'get-schema', 'get-settings', 'list-redirects', 'get-redirect', 'get-post-type-robots' ),
						'available'   => self::rankmath_available(),
						'requires'    => array(
							'name' => 'Rank Math',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/rankmath-write' => array(
						'label'       => __( 'Rank Math Write', 'emcp-tools' ),
						'description' => __( 'Update Rank Math post/term SEO metadata, create, update and delete redirects, and set robots defaults per post type.', 'emcp-tools' ),
						'badges'      => array(),
						'operations'  => array( 'update-post-seo', 'update-term-seo', 'create-redirect', 'update-redirect', 'delete-redirect', 'set-post-type-robots' ),
						'available'   => self::rankmath_available(),
						'requires'    => array(
							'name' => 'Rank Math',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_aioseo'                   => array(
				'platform' => 'plugins',
				'group'    => 'seo',
				'pro'      => true,
				'label'    => __( 'All in One SEO', 'emcp-tools' ),
				'note'     => __( 'All in One SEO exposed as two tools, one Read, one Write. Read/write post SEO metadata and read schema (structured data) + site settings.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/aioseo-read'  => array(
						'label'       => __( 'All in One SEO Read', 'emcp-tools' ),
						'description' => __( 'Read AIOSEO post SEO metadata, schema, and site settings.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'get-post-seo', 'get-schema', 'get-settings' ),
						'available'   => self::aioseo_available(),
						'requires'    => array(
							'name' => 'All in One SEO',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/aioseo-write' => array(
						'label'       => __( 'All in One SEO Write', 'emcp-tools' ),
						'description' => __( 'Update AIOSEO post SEO metadata.', 'emcp-tools' ),
						'badges'      => array(),
						'operations'  => array( 'update-post-seo' ),
						'available'   => self::aioseo_available(),
						'requires'    => array(
							'name' => 'All in One SEO',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_seopress'                 => array(
				'platform' => 'plugins',
				'group'    => 'seo',
				'pro'      => true,
				'label'    => __( 'SEOPress', 'emcp-tools' ),
				'note'     => __( 'SEOPress exposed as two tools, one Read, one Write. Read/write post & term SEO metadata and site settings; also read schema (structured data).', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/seopress-read'  => array(
						'label'       => __( 'SEOPress Read', 'emcp-tools' ),
						'description' => __( 'Read SEOPress post/term SEO metadata, schema, and site settings.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'get-post-seo', 'get-term-seo', 'get-settings', 'get-schema' ),
						'available'   => self::seopress_available(),
						'requires'    => array(
							'name' => 'SEOPress',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/seopress-write' => array(
						'label'       => __( 'SEOPress Write', 'emcp-tools' ),
						'description' => __( 'Update SEOPress post/term SEO metadata.', 'emcp-tools' ),
						'badges'      => array(),
						'operations'  => array( 'update-post-seo', 'update-term-seo' ),
						'available'   => self::seopress_available(),
						'requires'    => array(
							'name' => 'SEOPress',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_seoframework'             => array(
				'platform' => 'plugins',
				'group'    => 'seo',
				'pro'      => true,
				'label'    => __( 'The SEO Framework', 'emcp-tools' ),
				'note'     => __( 'The SEO Framework exposed as two tools, one Read, one Write. Read and write the SEO metadata (title, description, canonical, robots, social) it stores for posts and terms.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/seoframework-read'  => array(
						'label'       => __( 'The SEO Framework Read', 'emcp-tools' ),
						'description' => __( 'Read The SEO Framework post/term SEO metadata.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'get-post-seo', 'get-term-seo' ),
						'available'   => self::seoframework_available(),
						'requires'    => array(
							'name' => 'The SEO Framework',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/seoframework-write' => array(
						'label'       => __( 'The SEO Framework Write', 'emcp-tools' ),
						'description' => __( 'Update The SEO Framework post/term SEO metadata.', 'emcp-tools' ),
						'badges'      => array(),
						'operations'  => array( 'update-post-seo', 'update-term-seo' ),
						'available'   => self::seoframework_available(),
						'requires'    => array(
							'name' => 'The SEO Framework',
							'kind' => 'plugin',
						),
					),
				),
			),
			'wp_surerank'                 => array(
				'platform' => 'plugins',
				'group'    => 'seo',
				'pro'      => true,
				'label'    => __( 'SureRank', 'emcp-tools' ),
				'note'     => __( 'SureRank exposed as two tools, one Read, one Write. Read and write the SEO metadata (title, description, canonical, robots, social) SureRank stores for posts and terms.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/surerank-read'  => array(
						'label'       => __( 'SureRank Read', 'emcp-tools' ),
						'description' => __( 'Read SureRank post/term SEO metadata and site settings.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'get-post-seo', 'get-term-seo', 'get-settings' ),
						'available'   => self::surerank_available(),
						'requires'    => array(
							'name' => 'SureRank',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/surerank-write' => array(
						'label'       => __( 'SureRank Write', 'emcp-tools' ),
						'description' => __( 'Update SureRank post/term SEO metadata.', 'emcp-tools' ),
						'badges'      => array(),
						'operations'  => array( 'update-post-seo', 'update-term-seo' ),
						'available'   => self::surerank_available(),
						'requires'    => array(
							'name' => 'SureRank',
							'kind' => 'plugin',
						),
					),
				),
			),
			'theme_active'                => array(
				'platform' => 'themes',
				'label'    => __( 'Active Theme', 'emcp-tools' ),
				'note'     => __( 'Theme integrations are exposed as two tools, one Read, one Write, that bundle internal operations. The AI calls a tool with an operation name; toggle a tool to allow or block all of its operations at once.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/theme-read'  => array(
						'label'       => __( 'Theme Read', 'emcp-tools' ),
						'description' => __( 'Read the active theme: context (framework, block-theme, supports, menu locations, child status) and theme_mod values.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'get-theme-context', 'get-mods' ),
					),
					'emcp-tools/theme-write' => array(
						'label'       => __( 'Theme Write', 'emcp-tools' ),
						'description' => __( 'Set theme_mod values and create + activate a child theme so the agent can edit theme files (create-child-theme requires confirm:true).', 'emcp-tools' ),
						'badges'      => array(),
						'operations'  => array( 'set-mods', 'create-child-theme' ),
					),
				),
			),
			'theme_astra_spectra'         => array(
				'platform' => 'themes',
				'label'    => __( 'Astra + Spectra', 'emcp-tools' ),
				'note'     => __( 'The Astra theme and its Spectra blocks companion, grouped as one pack. Astra tools manage the theme\'s settings (enabled only when Astra is the active theme); Spectra tools give the block catalog + insertion (enabled only when the Spectra plugin is active). Toggles for an inactive component are disabled until you install and activate it.', 'emcp-tools' ),
				'notice'   => self::spectra_file_generation_notice(),
				'tools'    => array(
					'emcp-tools/astra-read'    => array(
						'label'       => __( 'Astra Read', 'emcp-tools' ),
						'description' => __( 'Read Astra settings (colors, typography, layout, header/footer) with value + type/label/group metadata.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'get-settings' ),
						'available'   => self::astra_available(),
						'requires'    => array(
							'name' => 'Astra',
							'kind' => 'theme',
						),
					),
					'emcp-tools/astra-write'   => array(
						'label'       => __( 'Astra Write', 'emcp-tools' ),
						'description' => __( 'Write Astra settings; non-allowlisted keys are reported in skipped[] and values Astra would not accept in rejected, with nothing written for them.', 'emcp-tools' ),
						'badges'      => array(),
						'operations'  => array( 'update-settings' ),
						'available'   => self::astra_available(),
						'requires'    => array(
							'name' => 'Astra',
							'kind' => 'theme',
						),
					),
					'emcp-tools/spectra-read'  => array(
						'label'       => __( 'Spectra Read', 'emcp-tools' ),
						'description' => __( 'Catalog of available Spectra blocks (list-blocks) and each block\'s real attributes + example markup (get-block-schema).', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'list-blocks', 'get-block-schema' ),
						'available'   => self::spectra_available(),
						'requires'    => array(
							'name' => 'Spectra',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/spectra-write' => array(
						'label'       => __( 'Spectra Write', 'emcp-tools' ),
						'description' => __( 'Insert a Spectra block into a post with a generated block_id (add-block); Spectra applies its own defaults.', 'emcp-tools' ),
						'badges'      => array(),
						'operations'  => array( 'add-block' ),
						'available'   => self::spectra_available(),
						'requires'    => array(
							'name' => 'Spectra',
							'kind' => 'plugin',
						),
					),
				),
			),
			'theme_kadence'               => array(
				'platform' => 'themes',
				'label'    => __( 'Kadence + Kadence Blocks', 'emcp-tools' ),
				'note'     => __( 'The Kadence theme and its Kadence Blocks companion, grouped as one pack. Kadence tools manage the theme\'s settings (enabled only when Kadence is the active theme); Kadence Blocks tools give the block catalog + insertion (enabled only when the Kadence Blocks plugin is active). Toggles for an inactive component are disabled until you install and activate it.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/kadence-read'         => array(
						'label'       => __( 'Kadence Read', 'emcp-tools' ),
						'description' => __( 'Read Kadence settings (palette, colors, typography, layout, buttons, header/footer) with value + type/label/group/shape metadata.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'get-settings' ),
						'available'   => self::kadence_available(),
						'requires'    => array(
							'name' => 'Kadence',
							'kind' => 'theme',
						),
					),
					'emcp-tools/kadence-write'        => array(
						'label'       => __( 'Kadence Write', 'emcp-tools' ),
						'description' => __( 'Write Kadence settings (theme_mods, and the global palette to its own option); non-allowlisted keys are reported in skipped[] and unsafe values in rejected, with nothing written for them.', 'emcp-tools' ),
						'badges'      => array(),
						'operations'  => array( 'update-settings' ),
						'available'   => self::kadence_available(),
						'requires'    => array(
							'name' => 'Kadence',
							'kind' => 'theme',
						),
					),
					'emcp-tools/kadence-blocks-read'  => array(
						'label'       => __( 'Kadence Blocks Read', 'emcp-tools' ),
						'description' => __( 'Catalog of available Kadence blocks (list-blocks) and each block\'s real attributes + example markup (get-block-schema).', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'list-blocks', 'get-block-schema' ),
						'available'   => self::kadence_blocks_available(),
						'requires'    => array(
							'name' => 'Kadence Blocks',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/kadence-blocks-write' => array(
						'label'       => __( 'Kadence Blocks Write', 'emcp-tools' ),
						'description' => __( 'Insert a Kadence block into a post with a generated uniqueID + scaffolded inner blocks (add-block).', 'emcp-tools' ),
						'badges'      => array(),
						'operations'  => array( 'add-block' ),
						'available'   => self::kadence_blocks_available(),
						'requires'    => array(
							'name' => 'Kadence Blocks',
							'kind' => 'plugin',
						),
					),
				),
			),
			'theme_generatepress'         => array(
				'platform' => 'themes',
				'label'    => __( 'GeneratePress + GenerateBlocks', 'emcp-tools' ),
				'note'     => __( 'The GeneratePress theme and its GenerateBlocks companion (Pro). GeneratePress tools manage the theme\'s settings (enabled only when GeneratePress is the active theme); GenerateBlocks tools give the block catalog + insertion (enabled only when the GenerateBlocks plugin is active). Toggles for an inactive component are disabled until you install and activate it.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/generatepress-read'   => array(
						'label'       => __( 'GeneratePress Read', 'emcp-tools' ),
						'description' => __( 'Read GeneratePress settings (global palette, colors, layout, typography) with value + type/label/group/shape metadata.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'get-settings' ),
						'available'   => self::generatepress_available(),
						'requires'    => array(
							'name' => 'GeneratePress',
							'kind' => 'theme',
						),
					),
					'emcp-tools/generatepress-write'  => array(
						'label'       => __( 'GeneratePress Write', 'emcp-tools' ),
						'description' => __( 'Write GeneratePress settings; non-allowlisted keys are reported in skipped[] and values GeneratePress would not accept in rejected, with nothing written for them.', 'emcp-tools' ),
						'badges'      => array(),
						'operations'  => array( 'update-settings' ),
						'available'   => self::generatepress_available(),
						'requires'    => array(
							'name' => 'GeneratePress',
							'kind' => 'theme',
						),
					),
					'emcp-tools/generateblocks-read'  => array(
						'label'       => __( 'GenerateBlocks Read', 'emcp-tools' ),
						'description' => __( 'Catalog of the GenerateBlocks V2 blocks (list-blocks) and each block\'s attributes + styles model (get-block-schema).', 'emcp-tools' ),
						'badges'      => array( 'read-only', 'pro' ),
						'operations'  => array( 'list-blocks', 'get-block-schema' ),
						'available'   => self::generateblocks_available(),
						'requires'    => array(
							'name' => 'GenerateBlocks',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/generateblocks-write' => array(
						'label'       => __( 'GenerateBlocks Write', 'emcp-tools' ),
						'description' => __( 'Insert a GenerateBlocks V2 block with a generated uniqueId, styles object + compiled css, and content (add-block).', 'emcp-tools' ),
						'badges'      => array( 'pro' ),
						'operations'  => array( 'add-block' ),
						'available'   => self::generateblocks_available(),
						'requires'    => array(
							'name' => 'GenerateBlocks',
							'kind' => 'plugin',
						),
					),
				),
			),
			'theme_betheme'               => array(
				'platform' => 'bebuilder',
				'pro'      => true,
				'label'    => __( 'BeTheme + BeBuilder', 'emcp-tools' ),
				'note'     => __( 'BeTheme (Muffin Group) and its BeBuilder page builder, as one pack. Read and write a curated set of the theme\'s 830 settings, and build page content as BeBuilder sections. Enabled only when BeTheme is the active theme. BeTheme\'s own template system is not covered here: use EMCP Themer, or BeTheme\'s Templates screen directly.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/betheme-read'  => array(
						'label'       => __( 'BeTheme Read', 'emcp-tools' ),
						'description' => __( 'Read theme context, curated settings (colors, typography, layout, header/footer, blog), the BeBuilder item catalog with per-item schemas, and a page\'s BeBuilder structure.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'get-context', 'get-settings', 'list-item-types', 'get-item-schema', 'get-page' ),
						'available'   => self::betheme_available(),
						'requires'    => array(
							'name' => 'BeTheme',
							'kind' => 'theme',
						),
					),
					'emcp-tools/betheme-write' => array(
						'label'       => __( 'BeTheme Write', 'emcp-tools' ),
						'description' => __( 'Write curated theme settings, replace a page\'s BeBuilder content, or append a section. Settings outside the curated list are reported in skipped[]; an unknown item type is refused rather than written.', 'emcp-tools' ),
						'badges'      => array(),
						'operations'  => array( 'update-settings', 'set-page', 'add-section' ),
						'available'   => self::betheme_available(),
						'requires'    => array(
							'name' => 'BeTheme',
							'kind' => 'theme',
						),
					),
				),
			),
			'theme_uncode'                => array(
				'platform' => 'themes',
				'pro'      => true,
				'label'    => __( 'Uncode', 'emcp-tools' ),
				'note'     => __( 'Uncode (Undsgn): theme options and Uncode Wireframes. Pages and Content Blocks are built with the WPBakery tools, which accept Uncode\'s own elements while Uncode is active. Enabled only when Uncode is the active theme (a child theme counts).', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/uncode-read'  => array(
						'label'       => __( 'Uncode Read', 'emcp-tools' ),
						'description' => __( 'Read the Uncode context, theme option sections and values with their types and choices, and the Wireframes catalog with per-Wireframe readiness.', 'emcp-tools' ),
						'badges'      => array( 'read-only', 'pro' ),
						'operations'  => array( 'get-context', 'list-option-sections', 'get-options', 'get-option-schema', 'list-wireframes', 'get-wireframe' ),
						'available'   => class_exists( 'EMCP_Tools_Uncode_Options' ) && EMCP_Tools_Uncode_Options::supported(),
						'requires'    => array(
							'name' => 'Uncode and Uncode Core 2.12.8 or later',
							'kind' => 'theme',
						),
					),
					'emcp-tools/uncode-write' => array(
						'label'       => __( 'Uncode Write', 'emcp-tools' ),
						'description' => __( 'Change Uncode theme options (type-checked, CSS rebuilt, undo from History) and prepare Wireframes placeholders.', 'emcp-tools' ),
						'badges'      => array( 'pro' ),
						'operations'  => array( 'update-options', 'prepare-wireframes' ),
						'available'   => class_exists( 'EMCP_Tools_Uncode_Options' ) && EMCP_Tools_Uncode_Options::supported(),
						'requires'    => array(
							'name' => 'Uncode and Uncode Core 2.12.8 or later',
							'kind' => 'theme',
						),
					),
				),
			),
			'theme_enfold'                => array(
				'platform' => 'themes',
				'pro'      => true,
				'label'    => __( 'Enfold', 'emcp-tools' ),
				'note'     => __( 'Enfold (Kriesi): theme options, read and changed by name, with the stylesheet rebuilt and undo in History. Keys and tokens are never shown. Pages built with Enfold\'s layout builder have their own tools under Page builders. Enabled only when Enfold is the active theme (a child theme counts).', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/enfold-read'  => array(
						'label'       => __( 'Enfold Read', 'emcp-tools' ),
						'description' => __( 'Read Enfold\'s theme option sections and options with label, type, choices and value. Keys and tokens are shown only as set or not set.', 'emcp-tools' ),
						'badges'      => array( 'read-only', 'pro' ),
						'operations'  => array( 'get-context', 'list-sections', 'get-options' ),
						'available'   => class_exists( 'EMCP_Tools_Enfold_Native' ) && EMCP_Tools_Enfold_Native::active(),
						'requires'    => array(
							'name' => 'Enfold 8.3.1 or later',
							'kind' => 'theme',
						),
					),
					'emcp-tools/enfold-write' => array(
						'label'       => __( 'Enfold Write', 'emcp-tools' ),
						'description' => __( 'Change Enfold theme options by name (checked by type, undo from History) and rebuild Enfold\'s stylesheet.', 'emcp-tools' ),
						'badges'      => array( 'pro' ),
						'operations'  => array( 'update-options', 'rebuild-css' ),
						'available'   => class_exists( 'EMCP_Tools_Enfold_Native' ) && EMCP_Tools_Enfold_Native::active(),
						'requires'    => array(
							'name' => 'Enfold 8.3.1 or later',
							'kind' => 'theme',
						),
					),
				),
			),
			'theme_blocksy'               => array(
				'platform' => 'themes',
				'label'    => __( 'Blocksy', 'emcp-tools' ),
				'note'     => __( 'Blocksy: its dynamic content blocks (query/tax-query loops, dynamic-data, about-me, socials, share-box, breadcrumbs, …) are free; its Blocksy Companion extensions (activate/deactivate) are Pro. Enabled when Blocksy Companion is active. Theme settings are reachable via the free Active Theme tools (theme-read/theme-write).', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/blocksy-blocks-read'      => array(
						'label'       => __( 'Blocksy Blocks Read', 'emcp-tools' ),
						'description' => __( 'Catalog of the Blocksy blocks (list-blocks) and each block\'s attributes (get-block-schema).', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
						'operations'  => array( 'list-blocks', 'get-block-schema' ),
						'available'   => self::blocksy_blocks_available(),
						'requires'    => array(
							'name' => 'Blocksy Companion',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/blocksy-blocks-write'     => array(
						'label'       => __( 'Blocksy Blocks Write', 'emcp-tools' ),
						'description' => __( 'Insert a Blocksy block into a post (add-block); query/tax-query get a scaffolded template child.', 'emcp-tools' ),
						'badges'      => array(),
						'operations'  => array( 'add-block' ),
						'available'   => self::blocksy_blocks_available(),
						'requires'    => array(
							'name' => 'Blocksy Companion',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/blocksy-extensions-read'  => array(
						'label'       => __( 'Blocksy Extensions Read', 'emcp-tools' ),
						'description' => __( 'List Blocksy Companion extensions with name, description, pro flag, and active status (list-extensions).', 'emcp-tools' ),
						'badges'      => array( 'read-only', 'pro' ),
						'operations'  => array( 'list-extensions' ),
						'available'   => self::blocksy_extensions_available(),
						'requires'    => array(
							'name' => 'Blocksy Companion',
							'kind' => 'plugin',
						),
					),
					'emcp-tools/blocksy-extensions-write' => array(
						'label'       => __( 'Blocksy Extensions Write', 'emcp-tools' ),
						'description' => __( 'Activate or deactivate a Blocksy Companion extension by slug.', 'emcp-tools' ),
						'badges'      => array( 'pro' ),
						'operations'  => array( 'activate-extension', 'deactivate-extension' ),
						'available'   => self::blocksy_extensions_available(),
						'requires'    => array(
							'name' => 'Blocksy Companion',
							'kind' => 'plugin',
						),
					),
				),
			),
			'link_replace'                => array(
				'platform' => 'wordpress',
				'pro'      => true,
				'label'    => __( 'Search and Replace', 'emcp-tools' ),
				'note'     => __( 'Change links across posts, pages, menus, custom fields and page builder data in one run. A dry run shows every change first, and each changed post gets its own History entry that undo restores exactly.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/search-replace' => array(
						'label'       => __( 'Search and Replace Links', 'emcp-tools' ),
						'description' => __( 'Up to 50 links per run, in post content, excerpts and custom fields, however they are stored. Nothing is written without a dry run. Needs an administrator with unfiltered HTML.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
					),
				),
			),
			'find_replace'                => array(
				'platform' => 'elementor',
				'pro'      => true,
				'label'    => __( 'Find and Replace', 'emcp-tools' ),
				'note'     => __( 'Find literal text across Elementor pages, preview a replacement, then replace it page by page. Each page gets its own History entry that undo restores exactly. Links, templates and global widgets are opt-in.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/find-text'    => array(
						'label'       => __( 'Find Text', 'emcp-tools' ),
						'description' => __( 'Every Elementor widget setting that holds a text, with excerpts, what can be replaced and what was skipped.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/replace-text' => array(
						'label'       => __( 'Replace Text', 'emcp-tools' ),
						'description' => __( 'Dry run first, then replaces the text page by page with one undoable History entry per page.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
					),
				),
			),
			'page'                        => array(
				'platform' => 'elementor',
				'label'    => __( 'Page Management', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/create-page'          => array(
						'label'       => __( 'Create Page', 'emcp-tools' ),
						'description' => __( 'Creates a new WordPress page with Elementor enabled.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/update-page-settings' => array(
						'label'       => __( 'Update Page Settings', 'emcp-tools' ),
						'description' => __( 'Updates Elementor page-level settings (layout, canvas, etc).', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/delete-page-content'  => array(
						'label'       => __( 'Delete Page Content', 'emcp-tools' ),
						'description' => __( 'Removes all Elementor content from a page.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
					),
					'emcp-tools/import-template'      => array(
						'label'       => __( 'Import Template', 'emcp-tools' ),
						'description' => __( 'Imports an Elementor template JSON into a page.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/export-page'          => array(
						'label'       => __( 'Export Page', 'emcp-tools' ),
						'description' => __( 'Exports a page\'s Elementor data as JSON.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/regenerate-css'       => array(
						'label'       => __( 'Regenerate CSS & Data', 'emcp-tools' ),
						'description' => __( 'Clears the Elementor CSS and render/asset caches of one page and writes its stylesheet again, or clears them site-wide with administrator permission and confirmation.', 'emcp-tools' ),
						'badges'      => array(),
					),
				),
			),
			'layout'                      => array(
				'platform' => 'elementor',
				'label'    => __( 'Layout & Structure', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/add-container'        => array(
						'label'       => __( 'Add Container', 'emcp-tools' ),
						'description' => __( 'Adds a new flexbox container to a page or inside another container.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/move-element'         => array(
						'label'       => __( 'Move Element', 'emcp-tools' ),
						'description' => __( 'Moves an element to a new parent or position.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/remove-element'       => array(
						'label'       => __( 'Remove Element', 'emcp-tools' ),
						'description' => __( 'Removes an element and all its children from the page.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
					),
					'emcp-tools/duplicate-element'    => array(
						'label'       => __( 'Duplicate Element', 'emcp-tools' ),
						'description' => __( 'Creates a deep copy of an element and inserts it after the original.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/update-container'     => array(
						'label'       => __( 'Update Container', 'emcp-tools' ),
						'description' => __( 'Updates settings on an existing container element.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/get-container-schema' => array(
						'label'       => __( 'Get Container Schema', 'emcp-tools' ),
						'description' => __( 'Returns the JSON schema for container settings.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/find-element'         => array(
						'label'       => __( 'Find Element', 'emcp-tools' ),
						'description' => __( 'Finds elements by type, settings, or CSS class within a page.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/update-element'       => array(
						'label'       => __( 'Update Element', 'emcp-tools' ),
						'description' => __( 'Updates settings on any element (widget or container) by ID. Also writes v4 atomic styles / editor_settings when included.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/batch-update'         => array(
						'label'       => __( 'Batch Update', 'emcp-tools' ),
						'description' => __( 'Applies multiple element updates in a single call.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/set-element-label'    => array(
						'label'       => __( 'Set Element Label', 'emcp-tools' ),
						'description' => __( 'Sets an element\'s Navigator label (editor_settings.title).', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/reorder-elements'     => array(
						'label'       => __( 'Reorder Elements', 'emcp-tools' ),
						'description' => __( 'Reorders child elements within a container.', 'emcp-tools' ),
						'badges'      => array(),
					),
				),
			),
			'widgets'                     => array(
				'platform' => 'elementor',
				'label'    => __( 'Widgets', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/add-free-widget' => array(
						'label'       => __( 'Add Widget', 'emcp-tools' ),
						'description' => __( 'Adds any free/core Elementor widget by type (discover with list-widgets / get-widget-schema).', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/add-pro-widget'  => array(
						'label'       => __( 'Add Pro Widget', 'emcp-tools' ),
						'description' => __( 'Adds an Elementor Pro / WooCommerce widget by type. Registers only when Elementor Pro is active.', 'emcp-tools' ),
						'badges'      => array( 'elementor-pro' ),
					),
					'emcp-tools/update-widget'   => array(
						'label'       => __( 'Update Widget', 'emcp-tools' ),
						'description' => __( 'Updates settings on an existing widget (partial merge).', 'emcp-tools' ),
						'badges'      => array(),
					),
				),
			),
			'template'                    => array(
				'platform' => 'elementor',
				'label'    => __( 'Templates', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/save-as-template'   => array(
						'label'       => __( 'Save as Template', 'emcp-tools' ),
						'description' => __( 'Saves the current page content as a reusable template.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/apply-template'     => array(
						'label'       => __( 'Apply Template', 'emcp-tools' ),
						'description' => __( 'Applies a saved template to a target page.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/create-elementor-theme-template' => array(
						'label'       => __( 'Create Elementor Theme Template', 'emcp-tools' ),
						'description' => __( 'Creates a native Elementor Pro theme builder template (header, footer, single, archive, etc). For the builder-agnostic EMCP Themer, use create-theme-template.', 'emcp-tools' ),
						'badges'      => array( 'elementor-pro' ),
					),
					'emcp-tools/set-elementor-template-conditions' => array(
						'label'       => __( 'Set Elementor Template Conditions', 'emcp-tools' ),
						'description' => __( 'Sets display conditions on a native Elementor Pro theme builder template.', 'emcp-tools' ),
						'badges'      => array( 'elementor-pro' ),
					),
					'emcp-tools/list-dynamic-tags'  => array(
						'label'       => __( 'List Dynamic Tags', 'emcp-tools' ),
						'description' => __( 'Lists all available dynamic tags and their categories.', 'emcp-tools' ),
						'badges'      => array( 'elementor-pro', 'read-only' ),
					),
					'emcp-tools/set-dynamic-tag'    => array(
						'label'       => __( 'Set Dynamic Tag', 'emcp-tools' ),
						'description' => __( 'Sets a dynamic tag on a specific element setting.', 'emcp-tools' ),
						'badges'      => array( 'elementor-pro' ),
					),
					'emcp-tools/create-popup'       => array(
						'label'       => __( 'Create Popup', 'emcp-tools' ),
						'description' => __( 'Creates an Elementor popup template.', 'emcp-tools' ),
						'badges'      => array( 'elementor-pro' ),
					),
					'emcp-tools/set-popup-settings' => array(
						'label'       => __( 'Set Popup Settings', 'emcp-tools' ),
						'description' => __( 'Sets triggers, conditions, and timing on a popup template.', 'emcp-tools' ),
						'badges'      => array( 'elementor-pro' ),
					),
				),
			),
			'global'                      => array(
				'platform' => 'elementor',
				'label'    => __( 'Global Settings', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/update-global-colors'     => array(
						'label'       => __( 'Update Global Colors', 'emcp-tools' ),
						'description' => __( 'Updates the site-wide Elementor color palette.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/update-global-typography' => array(
						'label'       => __( 'Update Global Typography', 'emcp-tools' ),
						'description' => __( 'Updates the site-wide Elementor typography presets.', 'emcp-tools' ),
						'badges'      => array(),
					),
				),
			),
			'composite'                   => array(
				'platform' => 'elementor',
				'label'    => __( 'Composite', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/build-page' => array(
						'label'       => __( 'Build Page', 'emcp-tools' ),
						'description' => __( 'Creates a complete page from a declarative structure in one call.', 'emcp-tools' ),
						'badges'      => array(),
					),
				),
			),
			'stock_images'                => array(
				'platform' => 'wordpress',
				'label'    => __( 'Stock & Media Images', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/list-media'      => array(
						'label'       => __( 'List Media', 'emcp-tools' ),
						'description' => __( 'Lists and searches images already in the WordPress Media Library (the site\'s own uploads).', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/get-media'       => array(
						'label'       => __( 'Get Media', 'emcp-tools' ),
						'description' => __( 'Full detail of one attachment (sizes, metadata, alt/caption).', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/upload-media'    => array(
						'label'       => __( 'Upload Media', 'emcp-tools' ),
						'description' => __( 'Upload a LOCAL file from the client machine into the Media Library by passing its base64 bytes (companion to sideload-image, which fetches a server-reachable URL). Only WordPress-allowed file types.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/update-media'    => array(
						'label'       => __( 'Update Media', 'emcp-tools' ),
						'description' => __( 'Edit an attachment\'s alt text, title, caption, description.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/delete-media'    => array(
						'label'       => __( 'Delete Media', 'emcp-tools' ),
						'description' => __( 'Delete an attachment (permanent; requires confirm).', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
					),
					'emcp-tools/search-images'   => array(
						'label'       => __( 'Search Images', 'emcp-tools' ),
						'description' => __( 'Searches a stock-photo provider (Unsplash, Pexels, or Pixabay) for images. Core WordPress tool, available without Elementor. Needs a free provider API key (Connection tab).', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/sideload-image'  => array(
						'label'       => __( 'Sideload Image', 'emcp-tools' ),
						'description' => __( 'Downloads an external image URL into the WordPress Media Library. Core WordPress tool, available without Elementor.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/add-stock-image' => array(
						'label'       => __( 'Add Stock Image', 'emcp-tools' ),
						'description' => __( 'Searches, downloads, and adds a stock image to the page in one call.', 'emcp-tools' ),
						'badges'      => array(),
					),
				),
			),
			'svg_icons'                   => array(
				'platform' => 'elementor',
				'label'    => __( 'SVG Icons', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/upload-svg-icon' => array(
						'label'       => __( 'Upload SVG Icon', 'emcp-tools' ),
						'description' => __( 'Uploads an SVG icon (from URL or raw markup) for use with icon/icon-box widgets.', 'emcp-tools' ),
						'badges'      => array(),
					),
				),
			),
			'custom_code'                 => array(
				'platform' => 'elementor',
				'label'    => __( 'Custom Code', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/add-custom-css'      => array(
						'label'       => __( 'Add Custom CSS', 'emcp-tools' ),
						'description' => __( 'Adds custom CSS to a specific element or the entire page.', 'emcp-tools' ),
						'badges'      => array( 'elementor-pro' ),
					),
					'emcp-tools/add-custom-js'       => array(
						'label'       => __( 'Add Custom JavaScript', 'emcp-tools' ),
						'description' => __( 'Adds a JavaScript snippet to a page via an HTML widget.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/add-code-snippet'    => array(
						'label'       => __( 'Add Code Snippet', 'emcp-tools' ),
						'description' => __( 'Creates a site-wide Custom Code snippet for head/body injection.', 'emcp-tools' ),
						'badges'      => array( 'elementor-pro' ),
					),
					'emcp-tools/list-code-snippets'  => array(
						'label'       => __( 'List Code Snippets', 'emcp-tools' ),
						'description' => __( 'Lists all existing Custom Code snippets.', 'emcp-tools' ),
						'badges'      => array( 'elementor-pro', 'read-only' ),
					),
					'emcp-tools/update-code-snippet' => array(
						'label'       => __( 'Update Code Snippet', 'emcp-tools' ),
						'description' => __( 'Changes the code, title, location, priority, status or jQuery option of a Custom Code snippet. Undo from History.', 'emcp-tools' ),
						'badges'      => array( 'elementor-pro' ),
					),
					'emcp-tools/delete-code-snippet' => array(
						'label'       => __( 'Delete Code Snippet', 'emcp-tools' ),
						'description' => __( 'Moves a Custom Code snippet to the trash, or deletes it permanently with confirm. Undo from History. Disabled by default.', 'emcp-tools' ),
						'badges'      => array( 'elementor-pro', 'destructive' ),
					),
				),
			),
		);

		// Atomic elements (Elementor 4.0+). The underlying abilities are only
		// registered when Elementor >= 4.0 is active, so we mirror that gate
		// here to avoid showing toggles for tools that don't exist.
		if ( class_exists( 'EMCP_Tools_Atomic_Props' ) && EMCP_Tools_Atomic_Props::is_atomic_supported() ) {
			$tools['atomic_layout'] = array(
				'platform' => 'elementor',
				'label'    => __( 'Atomic Layout (Elementor 4.0+)', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/detect-elementor-version' => array(
						'label'       => __( 'Detect Elementor Version', 'emcp-tools' ),
						'description' => __( 'Returns the Elementor version and whether atomic elements are supported.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/list-global-classes'      => array(
						'label'       => __( 'List Global Classes', 'emcp-tools' ),
						'description' => __( 'Resolves Class Manager "g-" class IDs to their names and CSS properties.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/create-global-class'      => array(
						'label'       => __( 'Create Global Class', 'emcp-tools' ),
						'description' => __( 'Create an Elementor v4 Global Class with a label + styles; returns the new g- id.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/update-global-class'      => array(
						'label'       => __( 'Update Global Class', 'emcp-tools' ),
						'description' => __( 'Update a Global Class label and/or its styles (per breakpoint/state).', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/delete-global-class'      => array(
						'label'       => __( 'Delete Global Class', 'emcp-tools' ),
						'description' => __( 'Delete a Global Class by g- id (also removes it from elements using it); requires confirm:true.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
					),
					'emcp-tools/reorder-global-classes'   => array(
						'label'       => __( 'Reorder Global Classes', 'emcp-tools' ),
						'description' => __( 'Set the Class Manager order (= CSS source order / specificity) of the v4 Global Classes.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/list-variables'           => array(
						'label'       => __( 'List Global Variables', 'emcp-tools' ),
						'description' => __( 'List Elementor design tokens with stable ids, values, types, and watermark.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/create-variable'          => array(
						'label'       => __( 'Create Global Variable', 'emcp-tools' ),
						'description' => __( 'Create an Elementor Global Variable design token.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/update-variable'          => array(
						'label'       => __( 'Update Global Variable', 'emcp-tools' ),
						'description' => __( 'Update a Global Variable label, value, type, or order.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/delete-variable'          => array(
						'label'       => __( 'Delete Global Variable', 'emcp-tools' ),
						'description' => __( 'Soft-delete a Global Variable; requires confirm:true.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
					),
					'emcp-tools/restore-variable'         => array(
						'label'       => __( 'Restore Global Variable', 'emcp-tools' ),
						'description' => __( 'Restore a soft-deleted Global Variable.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/batch-variables'          => array(
						'label'       => __( 'Batch Global Variables', 'emcp-tools' ),
						'description' => __( 'Atomically create, update, delete, or restore multiple design tokens.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
					),
					'emcp-tools/add-flexbox'              => array(
						'label'       => __( 'Add Flexbox', 'emcp-tools' ),
						'description' => __( 'Adds an atomic flexbox container (e-flexbox).', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/add-div-block'            => array(
						'label'       => __( 'Add Div Block', 'emcp-tools' ),
						'description' => __( 'Adds an atomic div-block container (e-div-block).', 'emcp-tools' ),
						'badges'      => array(),
					),
				),
			);

			$tools['atomic_widgets'] = array(
				'platform' => 'elementor',
				'label'    => __( 'Atomic Widgets (Elementor 4.0+)', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/add-atomic-widget'    => array(
						'label'       => __( 'Add Atomic Widget', 'emcp-tools' ),
						'description' => __( 'Universal: adds any atomic widget by type with raw $$type settings.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/update-atomic-widget' => array(
						'label'       => __( 'Update Atomic Widget', 'emcp-tools' ),
						'description' => __( 'Universal: partial-merge update on an existing atomic widget.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/add-atomic-heading'   => array(
						'label'       => __( 'Add Atomic Heading', 'emcp-tools' ),
						'description' => __( 'Adds an atomic heading element (e-heading).', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/add-atomic-paragraph' => array(
						'label'       => __( 'Add Atomic Paragraph', 'emcp-tools' ),
						'description' => __( 'Adds an atomic paragraph element (e-paragraph).', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/add-atomic-button'    => array(
						'label'       => __( 'Add Atomic Button', 'emcp-tools' ),
						'description' => __( 'Adds an atomic button element (e-button).', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/add-atomic-image'     => array(
						'label'       => __( 'Add Atomic Image', 'emcp-tools' ),
						'description' => __( 'Adds an atomic image element (e-image).', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/add-atomic-svg'       => array(
						'label'       => __( 'Add Atomic SVG', 'emcp-tools' ),
						'description' => __( 'Adds an atomic SVG element (e-svg).', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/add-atomic-youtube'   => array(
						'label'       => __( 'Add Atomic YouTube', 'emcp-tools' ),
						'description' => __( 'Adds an atomic YouTube embed (e-youtube).', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/add-atomic-video'     => array(
						'label'       => __( 'Add Atomic Video', 'emcp-tools' ),
						'description' => __( 'Adds an atomic self-hosted video (e-self-hosted-video).', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/add-atomic-divider'   => array(
						'label'       => __( 'Add Atomic Divider', 'emcp-tools' ),
						'description' => __( 'Adds an atomic divider element (e-divider).', 'emcp-tools' ),
						'badges'      => array(),
					),
				),
			);
		}

		// Brand Kits (Pro). Only shown to licensed sites — the underlying
		// abilities register only for Pro, matching this gate. No 'pro' badge so
		// they are NOT auto-disabled by maybe_apply_default_disabled_tools (this
		// is a headline Pro feature, on by default for licensed users).
		if (
			class_exists( 'EMCP_Tools_Pro_Brand_Kits' )
			&& EMCP_Tools_Pro_Brand_Kits::user_has_access()
		) {
			$tools['brand_kits'] = array(
				'platform' => 'elementor',
				'label'    => __( 'Brand Kits', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/list-brand-kits'           => array(
						'label'       => __( 'List Brand Kits', 'emcp-tools' ),
						'description' => __( 'Lists available premium brand kits from the cached library.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/apply-brand-kit'           => array(
						'label'       => __( 'Apply Brand Kit', 'emcp-tools' ),
						'description' => __( 'Applies a brand kit: replaces system colors + typography site-wide.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
					),
					'emcp-tools/replace-system-colors'     => array(
						'label'       => __( 'Replace System Colors', 'emcp-tools' ),
						'description' => __( 'Replaces the four Elementor system color slots atomically.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
					),
					'emcp-tools/replace-system-typography' => array(
						'label'       => __( 'Replace System Typography', 'emcp-tools' ),
						'description' => __( 'Replaces the four Elementor system typography slots atomically.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
					),
				),
			);
		}

		// PHP Code Snippets (Sandbox) — free, but capability-gated and powerful,
		// so all six ship disabled-by-default (maybe_apply_default_disabled_tools
		// v4) and the admin re-enables them here. There is no "activate" tool: an
		// AI can only create drafts; a human admin activates them on the Sandbox tab.
		$tools['php_snippets'] = array(
			'platform' => 'modules',
			'label'    => __( 'PHP Snippets (Sandbox)', 'emcp-tools' ),
			'tools'    => array(
				'emcp-tools/validate-php-snippet' => array(
					'label'       => __( 'Validate PHP Snippet', 'emcp-tools' ),
					'description' => __( 'Statically checks snippet code (parse + security scan) without storing or running it.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/create-php-snippet'   => array(
					'label'       => __( 'Create PHP Snippet', 'emcp-tools' ),
					'description' => __( 'Creates an INACTIVE draft snippet (validated; an admin must activate it before it runs).', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/update-php-snippet'   => array(
					'label'       => __( 'Update PHP Snippet', 'emcp-tools' ),
					'description' => __( 'Updates a snippet\'s code/settings and re-validates.', 'emcp-tools' ),
					'badges'      => array(),
				),
				'emcp-tools/get-php-snippet'      => array(
					'label'       => __( 'Get PHP Snippet', 'emcp-tools' ),
					'description' => __( 'Returns a snippet\'s code, status, shortcode, and validation report.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/list-php-snippets'    => array(
					'label'       => __( 'List PHP Snippets', 'emcp-tools' ),
					'description' => __( 'Lists PHP snippets with their status and run context.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/delete-php-snippet'   => array(
					'label'       => __( 'Delete PHP Snippet', 'emcp-tools' ),
					'description' => __( 'Permanently deletes a snippet and its sandbox file.', 'emcp-tools' ),
					'badges'      => array( 'destructive' ),
				),
			),
		);

		// Sandbox Cloud (export/import) — free, always-on. Lets a sandbox artifact
		// (custom widget/block/snippet) be exported as a portable bundle and
		// imported on another site, so authored sandbox code isn't stuck to one
		// install. Both read/write in nature but low-risk (data movement, not
		// arbitrary execution) — enabled-by-default, unlike the sandboxes themselves.
		$tools['sandbox_cloud'] = array(
			'platform' => 'modules',
			'label'    => __( 'Sandbox Cloud (Export / Import)', 'emcp-tools' ),
			'tools'    => array(
				'emcp-tools/export-sandbox-artifact' => array(
					'label'       => __( 'Export Sandbox Artifact', 'emcp-tools' ),
					'description' => __( 'Exports a custom widget/block/snippet as a portable bundle.', 'emcp-tools' ),
					'badges'      => array( 'read-only' ),
				),
				'emcp-tools/import-sandbox-artifact' => array(
					'label'       => __( 'Import Sandbox Artifact', 'emcp-tools' ),
					'description' => __( 'Imports a sandbox artifact bundle produced by export-sandbox-artifact.', 'emcp-tools' ),
					'badges'      => array(),
				),
			),
		);

		// Project Memory (Pro) — recall/remember/save-session-summary. Disabled by
		// default; the approved-guidance injection works with these off.
		$tools['memory'] = array(
			'platform' => 'modules',
			'pro'      => true,
			'label'    => __( 'Project Memory (Pro)', 'emcp-tools' ),
			'tools'    => array(
				'emcp-tools/recall'               => array(
					'label'       => __( 'Recall Project Memory', 'emcp-tools' ),
					'description' => __( 'Read approved guidance + recent session summaries so the agent does not re-guess site context.', 'emcp-tools' ),
					'badges'      => array( 'pro', 'read-only' ),
				),
				'emcp-tools/remember'             => array(
					'label'       => __( 'Remember Guidance', 'emcp-tools' ),
					'description' => __( 'Propose one guardrail/fact/convention/instruction. Stored pending until a human approves it.', 'emcp-tools' ),
					'badges'      => array( 'pro' ),
				),
				'emcp-tools/save-session-summary' => array(
					'label'       => __( 'Save Session Summary', 'emcp-tools' ),
					'description' => __( 'Record a session summary; the plugin attaches a factual digest of the actual changes.', 'emcp-tools' ),
					'badges'      => array( 'pro' ),
				),
			),
		);

		// EMCP Cloud — free module, but the tools only register once the site is
		// actually connected to a cloud account, so the whole section is gated on
		// that rather than showing toggles that control nothing.
		if ( class_exists( 'EMCP_Tools_Cloud_Module' ) && EMCP_Tools_Cloud_Module::is_enabled()
			&& class_exists( 'EMCP_Tools_Cloud' ) && EMCP_Tools_Cloud::is_connected() ) {
			$tools['cloud'] = array(
				'platform' => 'modules',
				'label'    => __( 'EMCP Cloud', 'emcp-tools' ),
				'note'     => __( 'Back up and sync your sandbox artifacts and settings to your EMCP Cloud account. These tools appear once this site is connected.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/cloud-status'         => array(
						'label'       => __( 'Cloud Status', 'emcp-tools' ),
						'description' => __( 'Plan, limits, and usage for the connected account.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/cloud-list'           => array(
						'label'       => __( 'Cloud List', 'emcp-tools' ),
						'description' => __( 'List the artifacts backed up to your account, optionally by kind.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/cloud-backup'         => array(
						'label'       => __( 'Cloud Backup', 'emcp-tools' ),
						'description' => __( 'Back up a local sandbox artifact (block, widget, or PHP snippet) to your account.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/cloud-pull'           => array(
						'label'       => __( 'Cloud Pull', 'emcp-tools' ),
						'description' => __( 'Pull a cloud artifact into this site by UUID. It lands as a new inactive draft.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/cloud-config-sync'    => array(
						'label'       => __( 'Cloud Config Sync', 'emcp-tools' ),
						'description' => __( 'Push or pull a config blob (settings, brand kit, tool toggles) to or from EMCP Cloud.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/cloud-config-inspect' => array(
						'label'       => __( 'Inspect Managed Settings', 'emcp-tools' ),
						'description' => __( 'Read the fixed managed settings allowlist for Cloud profile previews. No settings are changed.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/cloud-safe-updates'   => array(
						'label'       => __( 'Cloud Safe Updates', 'emcp-tools' ),
						'description' => __( 'Inspect WordPress updates and prepare an approved maintenance window with independent snapshot recovery.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
					),
					'emcp-tools/cloud-config-deploy'  => array(
						'label'       => __( 'Deploy Managed Settings', 'emcp-tools' ),
						'description' => __( 'Apply an explicitly approved revision, read its receipt, or restore its before-image when affected settings have not changed.', 'emcp-tools' ),
						'badges'      => array(),
					),
				),
			);

			$tools['marketplace'] = array(
				'platform' => 'modules',
				'label'    => __( 'Marketplace', 'emcp-tools' ),
				'note'     => __( 'Browse and install published EMCP Cloud marketplace listings. An install always lands as a new inactive draft for you to review before it runs.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/cloud-marketplace-list'    => array(
						'label'       => __( 'Marketplace List', 'emcp-tools' ),
						'description' => __( 'Browse published marketplace listings (blocks, widgets, snippets).', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/cloud-marketplace-install' => array(
						'label'       => __( 'Marketplace Install', 'emcp-tools' ),
						'description' => __( 'Install a listing by slug. It is imported as a new inactive draft.', 'emcp-tools' ),
						'badges'      => array(),
					),
				),
			);
		}

		// Image Optimization — free, opt-in module (it mutates uploads). One tool;
		// the compression and WebP pipeline itself is settings, not MCP surface.
		if ( class_exists( 'EMCP_Tools_Image_Optimization_Module' ) && EMCP_Tools_Image_Optimization_Module::module_is_active() ) {
			$tools['image_optimization'] = array(
				'platform' => 'modules',
				'label'    => __( 'Image Optimization', 'emcp-tools' ),
				'note'     => __( 'Compression, WebP generation, and the bulk optimizer are configured on the Modules tab. This is the one operation exposed over MCP.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/resize-media' => array(
						'label'       => __( 'Resize Media', 'emcp-tools' ),
						'description' => __( 'Resize a Media Library image in place (scale to fit, or crop to exact size). The attachment id and URLs are unchanged, and the original is backed up.', 'emcp-tools' ),
						'badges'      => array(),
					),
				),
			);
		}

		// EMCP Themer — free, module-gated. The template CPT lives under its own
		// top-level menu, but the tools belong on this grid like every other
		// domain, so an admin can see and toggle them individually. All nine are
		// on by default; the module toggle on the Modules tab remains the single
		// kill switch for the whole feature.
		if ( class_exists( 'EMCP_Tools_Themer_Module' ) && EMCP_Tools_Themer_Module::is_enabled() ) {
			$tools['themer'] = array(
				'platform' => 'modules',
				'label'    => __( 'EMCP Themer (theme builder)', 'emcp-tools' ),
				'note'     => __( 'Build headers, footers, and single/archive/search/404 layouts with any page builder, then decide where each one applies. Template CONTENT is built with the Gutenberg or Elementor tools against the returned template_id; these tools create and route the templates.', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/create-theme-template'   => array(
						'label'       => __( 'Create Theme Template', 'emcp-tools' ),
						'description' => __( 'Create a typed theme template (header, footer, single, archive, search, 404).', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/list-theme-templates'    => array(
						'label'       => __( 'List Theme Templates', 'emcp-tools' ),
						'description' => __( 'List theme templates, optionally filtered by type.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/get-theme-template'      => array(
						'label'       => __( 'Get Theme Template', 'emcp-tools' ),
						'description' => __( 'Full detail for one template: type, conditions, detected builder, content status.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/update-theme-template'   => array(
						'label'       => __( 'Update Theme Template', 'emcp-tools' ),
						'description' => __( "Update a template's title or type.", 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/set-template-conditions' => array(
						'label'       => __( 'Set Template Conditions', 'emcp-tools' ),
						'description' => __( 'Set where a template applies. Granular selectors, Exclude rules, and priority require Pro.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/delete-theme-template'   => array(
						'label'       => __( 'Delete Theme Template', 'emcp-tools' ),
						'description' => __( 'Delete a theme template.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
					),
					'emcp-tools/resolve-template'        => array(
						'label'       => __( 'Resolve Template', 'emcp-tools' ),
						'description' => __( 'Show which template wins each slot (header/body/footer) for a given post or context. Use it to debug conditions.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/list-condition-targets'  => array(
						'label'       => __( 'List Condition Targets', 'emcp-tools' ),
						'description' => __( 'Discovery: the selectors and objects a template can target, so conditions are built from real values.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/list-dynamic-sources'    => array(
						'label'       => __( 'List Dynamic Sources', 'emcp-tools' ),
						'description' => __( 'Discovery: the dynamic sources this site offers, what each produces, and where each can be used (widget, block, Elementor tag, block binding).', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
				),
			);
		}

		// Themer PHP Templates — free, capability-gated + master-switch-gated;
		// disabled by default. AI authors DRAFTS; a human attaches one in a
		// template metabox (the execution gate). Registered only when the Themer
		// module is active, alongside where the feature actually lives.
		if ( class_exists( 'EMCP_Tools_Themer_Module' ) && EMCP_Tools_Themer_Module::is_enabled() ) {
			$tools['themer_php'] = array(
				'platform' => 'modules',
				'label'    => __( 'Themer PHP Templates', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/create-theme-php-template' => array(
						'label'       => __( 'Create Theme PHP Template', 'emcp-tools' ),
						'description' => __( 'Create a validated DRAFT PHP region template (never runs until a human attaches it).', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/list-theme-php-templates'  => array(
						'label'       => __( 'List Theme PHP Templates', 'emcp-tools' ),
						'description' => __( 'List draft PHP templates.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/get-theme-php-template'    => array(
						'label'       => __( 'Get Theme PHP Template', 'emcp-tools' ),
						'description' => __( 'Return one PHP template with its validation report.', 'emcp-tools' ),
						'badges'      => array( 'read-only' ),
					),
					'emcp-tools/update-theme-php-template' => array(
						'label'       => __( 'Update Theme PHP Template', 'emcp-tools' ),
						'description' => __( 'Update a PHP template and re-validate.', 'emcp-tools' ),
						'badges'      => array(),
					),
					'emcp-tools/delete-theme-php-template' => array(
						'label'       => __( 'Delete Theme PHP Template', 'emcp-tools' ),
						'description' => __( 'Delete a PHP template and its sandbox file.', 'emcp-tools' ),
						'badges'      => array( 'destructive' ),
					),
				),
			);
		}

		// SEO & Accessibility toolkit (Pro) + Widget Builder (Pro). ALWAYS added
		// to the catalog so free users see the (locked) Pro surface; get_all_tools()
		// flags each 'pro' category "Requires EMCP Pro" and disables its toggles on
		// free builds, and the abilities themselves stay license-gated. Bare block
		// keeps the two category assignments grouped.
		{
			$tools['seo'] = array(
				'platform' => 'wordpress',
				'pro'      => true,
				'label'    => __( 'SEO', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/audit-page-seo'         => array(
						'label'       => __( 'Audit Page SEO', 'emcp-tools' ),
						'description' => __( 'Scored on-page SEO report (H1, title/meta, canonical, alts, links, word count).', 'emcp-tools' ),
						'badges'      => array( 'pro', 'read-only' ),
					),
					'emcp-tools/extract-keywords-from-content' => array(
						'label'       => __( 'Extract Keywords', 'emcp-tools' ),
						'description' => __( 'Frequency keyword + phrase extraction from page content.', 'emcp-tools' ),
						'badges'      => array( 'pro', 'read-only' ),
					),
					'emcp-tools/generate-meta-tags'     => array(
						'label'       => __( 'Generate Meta Tags', 'emcp-tools' ),
						'description' => __( 'Proposes (apply:true writes to Yoast/Rank Math) an SEO title and meta description. Dry-run by default.', 'emcp-tools' ),
						'badges'      => array( 'pro' ),
					),
					'emcp-tools/generate-schema-markup' => array(
						'label'       => __( 'Generate Schema Markup', 'emcp-tools' ),
						'description' => __( 'Generates (apply:true writes) JSON-LD structured data (Article, LocalBusiness, FAQPage, VacationRental, etc.) for any post type, in the page head or an Elementor widget, after checking the page for duplicates. Dry-run by default.', 'emcp-tools' ),
						'badges'      => array( 'pro' ),
					),
					'emcp-tools/list-page-schema'       => array(
						'label'       => __( 'List Page Schema', 'emcp-tools' ),
						'description' => __( 'Lists the JSON-LD on a published page, with its types, rating markup and where it comes from, so new schema is not added twice. Read-only.', 'emcp-tools' ),
						'badges'      => array( 'pro', 'read-only' ),
					),
					'emcp-tools/set-social-image'       => array(
						'label'       => __( 'Set Social Image', 'emcp-tools' ),
						'description' => __( 'Sets the Open Graph + Twitter share image (Yoast / Rank Math) so link previews use the image you choose, not the first content image.', 'emcp-tools' ),
						'badges'      => array( 'pro' ),
					),
				),
			);

			$tools['a11y'] = array(
				'platform' => 'elementor',
				'label'    => __( 'Accessibility', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/audit-page-a11y'           => array(
						'label'       => __( 'Audit Page Accessibility', 'emcp-tools' ),
						'description' => __( 'WCAG-oriented report: contrast, alts, heading order, link text, form labels.', 'emcp-tools' ),
						'badges'      => array( 'pro', 'read-only' ),
					),
					'emcp-tools/fix-color-contrast'        => array(
						'label'       => __( 'Fix Color Contrast', 'emcp-tools' ),
						'description' => __( 'Proposes (apply:true to write) adjusted text colors so failing pairs meet WCAG AA. Dry-run by default.', 'emcp-tools' ),
						'badges'      => array( 'pro', 'destructive' ),
					),
					'emcp-tools/add-alt-text-from-context' => array(
						'label'       => __( 'Add Alt Text from Context', 'emcp-tools' ),
						'description' => __( 'Proposes (apply:true to write) alt text for images lacking it, from filename/heading/title. Dry-run by default.', 'emcp-tools' ),
						'badges'      => array( 'pro', 'destructive' ),
					),
				),
			);

			$tools['widget_builder'] = array(
				'platform' => 'elementor',
				'pro'      => true,
				'label'    => __( 'Widget Builder (Pro)', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/list-control-types'   => array(
						'label'       => __( 'List Control Types', 'emcp-tools' ),
						'description' => __( 'Returns the control types and template syntax for building widget specs.', 'emcp-tools' ),
						'badges'      => array( 'pro', 'read-only' ),
					),
					'emcp-tools/validate-widget-spec' => array(
						'label'       => __( 'Validate Widget Spec', 'emcp-tools' ),
						'description' => __( 'Validates a widget spec and dry-runs the generator without saving.', 'emcp-tools' ),
						'badges'      => array( 'pro', 'read-only' ),
					),
					'emcp-tools/create-custom-widget' => array(
						'label'       => __( 'Create Custom Widget', 'emcp-tools' ),
						'description' => __( 'Generates a custom Elementor widget from a spec into an isolated sandbox as an inactive draft. You activate it in Sandbox, Widgets.', 'emcp-tools' ),
						'badges'      => array( 'pro' ),
					),
					'emcp-tools/update-custom-widget' => array(
						'label'       => __( 'Update Custom Widget', 'emcp-tools' ),
						'description' => __( 'Replaces a custom widget\'s spec and regenerates its code.', 'emcp-tools' ),
						'badges'      => array( 'pro' ),
					),
					'emcp-tools/get-custom-widget'    => array(
						'label'       => __( 'Get Custom Widget', 'emcp-tools' ),
						'description' => __( 'Returns a custom widget\'s spec, generated PHP, status, and last error.', 'emcp-tools' ),
						'badges'      => array( 'pro', 'read-only' ),
					),
					'emcp-tools/list-custom-widgets'  => array(
						'label'       => __( 'List Custom Widgets', 'emcp-tools' ),
						'description' => __( 'Lists all generated custom widgets with their status.', 'emcp-tools' ),
						'badges'      => array( 'pro', 'read-only' ),
					),
					'emcp-tools/set-widget-status'    => array(
						'label'       => __( 'Set Widget Status', 'emcp-tools' ),
						'description' => __( 'Returns a custom widget to draft. Activation is yours, in Sandbox, Widgets.', 'emcp-tools' ),
						'badges'      => array( 'pro' ),
					),
					'emcp-tools/delete-custom-widget' => array(
						'label'       => __( 'Delete Custom Widget', 'emcp-tools' ),
						'description' => __( 'Permanently deletes a custom widget and its sandbox file.', 'emcp-tools' ),
						'badges'      => array( 'pro', 'destructive' ),
					),
				),
			);

			$tools['block_builder'] = array(
				'platform' => 'gutenberg',
				'pro'      => true,
				'label'    => __( 'Block Builder (Pro)', 'emcp-tools' ),
				'tools'    => array(
					'emcp-tools/list-block-control-types' => array(
						'label'       => __( 'List Block Control Types', 'emcp-tools' ),
						'description' => __( 'Returns the attribute types and template syntax for building block specs.', 'emcp-tools' ),
						'badges'      => array( 'pro', 'read-only' ),
					),
					'emcp-tools/validate-block-spec'      => array(
						'label'       => __( 'Validate Block Spec', 'emcp-tools' ),
						'description' => __( 'Validates a block spec and dry-runs the generator without saving.', 'emcp-tools' ),
						'badges'      => array( 'pro', 'read-only' ),
					),
					'emcp-tools/create-custom-block'      => array(
						'label'       => __( 'Create Custom Block', 'emcp-tools' ),
						'description' => __( 'Generates a custom Gutenberg block from a spec into an isolated sandbox as an inactive draft. You activate it in Sandbox, Blocks.', 'emcp-tools' ),
						'badges'      => array( 'pro' ),
					),
					'emcp-tools/update-custom-block'      => array(
						'label'       => __( 'Update Custom Block', 'emcp-tools' ),
						'description' => __( 'Replaces a custom block\'s spec and regenerates its code.', 'emcp-tools' ),
						'badges'      => array( 'pro' ),
					),
					'emcp-tools/get-custom-block'         => array(
						'label'       => __( 'Get Custom Block', 'emcp-tools' ),
						'description' => __( 'Returns a custom block\'s spec, generated code, status, and last error.', 'emcp-tools' ),
						'badges'      => array( 'pro', 'read-only' ),
					),
					'emcp-tools/list-custom-blocks'       => array(
						'label'       => __( 'List Custom Blocks', 'emcp-tools' ),
						'description' => __( 'Lists all generated custom blocks with their status.', 'emcp-tools' ),
						'badges'      => array( 'pro', 'read-only' ),
					),
					'emcp-tools/set-block-status'         => array(
						'label'       => __( 'Set Block Status', 'emcp-tools' ),
						'description' => __( 'Returns a custom block to draft. Activation is yours, in Sandbox, Blocks.', 'emcp-tools' ),
						'badges'      => array( 'pro' ),
					),
					'emcp-tools/delete-custom-block'      => array(
						'label'       => __( 'Delete Custom Block', 'emcp-tools' ),
						'description' => __( 'Permanently deletes a custom block and its sandbox file.', 'emcp-tools' ),
						'badges'      => array( 'pro', 'destructive' ),
					),
				),
			);
			}

			if ( class_exists( 'EMCP_Tools_Bricks_Integration' ) ) {
				$tools = array_merge( $tools, EMCP_Tools_Bricks_Integration::admin_categories() );
			}
			if ( class_exists( 'EMCP_Tools_Beaver_Integration' ) ) {
				$tools = array_merge( $tools, EMCP_Tools_Beaver_Integration::admin_categories() ); }
			if ( class_exists( 'EMCP_Tools_Visual_Composer_Integration' ) ) {
				$tools = array_merge( $tools, EMCP_Tools_Visual_Composer_Integration::admin_categories() ); }
			if ( class_exists( 'EMCP_Tools_Enfold_Integration' ) ) {
				$tools = array_merge( $tools, EMCP_Tools_Enfold_Integration::admin_categories() ); }
			if ( class_exists( 'EMCP_Tools_WPBakery_Integration' ) ) {
				$tools = array_merge( $tools, EMCP_Tools_WPBakery_Integration::admin_categories() ); }
			if ( class_exists( 'EMCP_Tools_Kirki_Integration' ) ) {
				$tools = array_merge( $tools, EMCP_Tools_Kirki_Integration::admin_categories() ); }
			if ( class_exists( 'EMCP_Tools_Oxygen_Integration' ) ) {
				$tools = array_merge( $tools, EMCP_Tools_Oxygen_Integration::admin_categories() ); }
			if ( class_exists( 'EMCP_Tools_Breakdance_Integration' ) ) {
				$tools = array_merge( $tools, EMCP_Tools_Breakdance_Integration::admin_categories() );
			}
			if ( class_exists( 'EMCP_Tools_Avada_Integration' ) ) {
				$tools = array_merge( $tools, EMCP_Tools_Avada_Integration::admin_categories() );
			}
			if ( class_exists( 'EMCP_Tools_Flatsome_Integration' ) ) {
				$tools = array_merge( $tools, EMCP_Tools_Flatsome_Integration::admin_categories(), EMCP_Tools_Flatsome_Theme_Integration::admin_categories() ); }
			if ( class_exists( 'EMCP_Tools_Thrive_Integration' ) ) {
				$tools = array_merge( $tools, EMCP_Tools_Thrive_Integration::admin_categories() ); }
			if ( class_exists( 'EMCP_Tools_Divi_Integration' ) ) {
				$tools = array_merge( $tools, EMCP_Tools_Divi_Integration::admin_categories() );
			}
			foreach ( array(
				'theme_astra_spectra' => array( 'spectra', 'Astra' ),
				'theme_kadence'       => array( 'kadence-blocks', 'Kadence' ),
				'theme_generatepress' => array( 'generateblocks', 'GeneratePress' ),
			) as $category => $split ) {
				if ( ! isset( $tools[ $category ] ) ) {
					continue; }
				[$id, $label]                = $split;
				$tools[ $category ]['label'] = $label;
				$tools[ $category ]['note']  = 'Theme settings only. The block plugin has its own integration and tools tab.';
				unset( $tools[ $category ]['notice'] );
				$compat = array();
				foreach ( array( 'read', 'write' ) as $mode ) {
					$slug = 'emcp-tools/' . $id . '-' . $mode;
					if ( isset( $tools[ $category ]['tools'][ $slug ] ) ) {
						$compat[ $slug ] = $tools[ $category ]['tools'][ $slug ];
						unset( $tools[ $category ]['tools'][ $slug ] ); }
				}
				$tools[ $id . '_compatibility' ] = array(
					'platform' => $id,
					'label'    => 'Compatibility',
					'note'     => 'Existing dispatcher names remain supported. Use individual tools for new workflows.',
					'pro'      => $id === 'generateblocks',
					'tools'    => $compat,
				);
			}
			// Preserve existing tool names and choices while separating their owners.
			$blocksy_legacy                        = $tools['theme_blocksy']['tools'];
			$tools['blocksy-blocks_compatibility'] = array(
				'platform' => 'blocksy-blocks',
				'label'    => __( 'Compatibility', 'emcp-tools' ),
				'pro'      => false,
				'tools'    => array_intersect_key( $blocksy_legacy, array_flip( array( 'emcp-tools/blocksy-blocks-read', 'emcp-tools/blocksy-blocks-write' ) ) ),
			);
			$tools['blocksy_companion_extensions'] = array(
				'platform' => 'plugins',
				'group'    => 'other',
				'label'    => __( 'Blocksy Companion: Extensions', 'emcp-tools' ),
				'pro'      => true,
				'tools'    => array_intersect_key( $blocksy_legacy, array_flip( array( 'emcp-tools/blocksy-extensions-read', 'emcp-tools/blocksy-extensions-write' ) ) ),
			);
			unset( $tools['theme_blocksy'] );
			foreach ( array(
				'blocksy-theme'   => array( 'themes', 'Blocksy Theme', 'EMCP_Tools_Blocksy_Theme_Integration', array( 'get-context', 'get-settings', 'get-design-settings' ), array( 'update-settings' ) ),
				'blocksy-content' => array( 'plugins', 'Blocksy Companion: Content Blocks', 'EMCP_Tools_Blocksy_Content_Integration', array( 'get-context', 'list-content-blocks', 'get-content-block', 'list-hooks' ), array( 'create-content-block', 'update-content-block', 'publish-content-block', 'unpublish-content-block' ) ),
			) as $id => $spec ) {
				$entries = array();
				foreach ( array( 'read', 'write' ) as $mode ) {
					$entries[ 'emcp-tools/' . $id . '-' . $mode ] = array(
						'label'       => $spec[1] . ' ' . ucfirst( $mode ),
						'description' => $id === 'blocksy-theme' ? __( 'Native theme layout settings and read-only design configuration.', 'emcp-tools' ) : __( 'Native Pro templates, hooks and popups. Create disabled drafts, edit content and explicitly publish.', 'emcp-tools' ),
						'operations'  => $spec[ $mode === 'read' ? 3 : 4 ],
						'badges'      => $id === 'blocksy-theme' ? ( $mode === 'read' ? array( 'read-only' ) : array() ) : ( $mode === 'read' ? array( 'read-only', 'pro' ) : array( 'pro' ) ),
						'available'   => class_exists( $spec[2] ) && ( new $spec[2]() )->is_available(),
						'requires'    => array(
							'name' => $id === 'blocksy-theme' ? 'Blocksy' : 'Blocksy Companion Pro',
							'kind' => $id === 'blocksy-theme' ? 'theme' : 'plugin',
						),
					); }
				$tools[ $id ] = array(
					'platform' => $spec[0],
					'group'    => 'other',
					'label'    => $spec[1],
					'pro'      => $id !== 'blocksy-theme',
					'tools'    => $entries,
				);
			}
			$tools                                = array_merge( $tools, EMCP_Tools_Block_Pack_Integration::admin_categories() );
			$tools['spectra_discovery']['notice'] = self::spectra_file_generation_notice();
			return $tools;
	}
}
