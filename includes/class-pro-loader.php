<?php
/**
 * Loads Pro-tier units only when the private `pro/` overlay is present.
 *
 * The free plugin ships without any Pro file. Every Pro require + every Pro
 * instantiation/hook-wire goes through here, each guarded by file_exists /
 * class_exists, so the free plugin runs with zero Pro references and no fatals.
 * The runtime can_use_premium_code() license gate remains inside each Pro unit.
 *
 * Dual-root path resolution lets the same code serve two layouts:
 *   1. EMCP_TOOLS_DIR . $rel          — premium BUILD (pro/* overlaid onto plugin paths)
 *   2. EMCP_TOOLS_DIR . 'pro/' . $rel — DEV checkout (private submodule at pro/)
 * so developers edit files in pro/ directly with no in-place copies or sync.
 *
 * @package EMCP_Tools
 */

defined( 'ABSPATH' ) || exit;

/**
 * Loads Pro files only when the private pro/ overlay is present.
 */
final class EMCP_Tools_Pro_Loader {

	/** Pro class files, in load order. Relative to the Pro root. */
	private const FILES = array(
		'includes/class-schema-head.php',
		'includes/flatsome/class-flatsome-native.php',
		'includes/flatsome/class-flatsome-writer.php',
		'includes/wpbakery/class-wpbakery-history.php',
		'includes/uncode/class-uncode-wireframes-import.php',
		'includes/uncode/class-uncode-store.php',
		'includes/uncode/class-uncode-receipts.php',
		'includes/uncode/class-uncode-options.php',
		'includes/uncode/class-uncode-option-validator.php',
		'includes/uncode/class-uncode-option-writer.php',
		'includes/uncode/class-uncode-css-native.php',
		'includes/uncode/class-uncode-css.php',
		'includes/uncode/class-uncode-history.php',
		'includes/abilities/ultimate-member/class-ultimate-member-api.php',
		'includes/abilities/sitekit/class-sitekit-api.php',
		'includes/abilities/sitekit/class-sitekit-search-console-api.php',
		'includes/search-console/class-sc-transport.php',
		'includes/search-console/class-sc-client.php',
		'includes/search-console/class-sc-connection.php',
		'includes/abilities/ultimate-member/class-ultimate-member-writer.php',
		'includes/class-sandbox-template-compiler.php',
		// Runtime, not MCP surface: generated widgets call it on every front-end render.
		'includes/class-widget-query.php',
		'includes/class-shortcode-registry.php',
		'includes/remote/interface-remote-preset.php',
		'includes/remote/class-remote-source.php',
		'includes/remote/class-remote-preset-openweather.php',
		'includes/remote/class-remote-preset-google-reviews.php',
		'includes/remote/class-remote-preset-yelp.php',
		'includes/remote/class-remote-preset-json.php',
		'includes/class-block-store.php',
		'includes/class-block-loader.php',
		// Project Memory (Pro).
		'includes/memory/class-memory-store.php',
		'includes/memory/class-memory-digest.php',
		'includes/memory/class-memory-injector.php',
		'includes/memory/class-memory-enforcer.php',
		'includes/memory/class-memory-summarizer.php',
		// GSAP Integration (Pro): local asset catalog and runtime registration.
		'includes/gsap/class-gsap-assets.php',
		// Backup / Migrate / Sync MCP tools (Pro). The engine classes load with
		// the module on init:5; this ability class is loaded here so the registrar
		// (wp_abilities_api_init, earlier) can register the group when the module
		// is enabled. Executors lazy-load the engines defensively.
		// Forms integrations (Pro adapters; the base + CF7 are free-tree).
		// Elementor addon widget packs (discovery + curation only; placement
		// stays on the generic add-free-widget tool).
		// SEO integrations (Pro adapters; the base + Slim SEO are free-tree).
		// GeneratePress + GenerateBlocks theme integration (Pro).
		// Blocksy Companion extensions and Content Blocks (Pro); the theme settings and blocks are free since 3.24.0.
		'includes/class-skill-catalog.php',
		'includes/skills/class-custom-skills.php',
		'includes/class-page-snapshot-pro.php',
		'includes/admin/class-pro-brand-kits.php',
		// Loaded here, not lazily: Themer_Pro::init() guards on class_exists, so a
		// missing file silently drops every Pro dynamic source instead of erroring.
		'includes/themer/dynamic/class-themer-dynamic-pro.php',
		'includes/themer/class-themer-pro-matchers.php',
		'includes/themer/class-themer-pro-conditions.php',
		// Alternate Loop Item templates render on the front end, so runtime.
		'includes/themer/class-themer-loop-pro.php',
		'includes/themer/class-themer-pro.php',
		// FunnelKit History (3.19.0): runtime, because an undo from the admin History screen
		// and the import-job cron run outside the MCP surface.
		'includes/abilities/funnelkit/class-funnelkit-rows.php',
		'includes/abilities/funnelkit/class-funnelkit-graph.php',
		'includes/abilities/funnelkit/class-funnelkit-history.php',
		// Polylang and page text (3.19.0): the writer, the sync guard and both History owners are
		// runtime, because an undo from the admin History screen runs outside the MCP surface.
		'includes/page-text/class-page-text-writer.php',
		'includes/page-text/class-page-text-history.php',
		'includes/abilities/polylang/class-polylang-sync-guard.php',
		'includes/abilities/polylang/class-polylang-history.php',
		// TranslatePress (3.19.0): the render guard runs in the rendered front-end request, and
		// History undoes from the admin History screen, both outside the MCP surface.
		'includes/abilities/translatepress/class-translatepress-render-guard.php',
		'includes/abilities/translatepress/class-translatepress-history.php',
		// Code Snippets (3.23.0): History undoes from the admin History screen, outside the MCP surface.
		'includes/abilities/code-snippets/class-code-snippets-api.php',
		'includes/abilities/code-snippets/class-code-snippets-boundary.php',
		'includes/abilities/code-snippets/class-code-snippets-writer.php',
		'includes/abilities/code-snippets/class-code-snippets-history.php',
		// Crocoblock: History undoes from the admin History screen, outside the MCP surface.
		'includes/abilities/crocoblock/shared/class-jet-runtime.php',
		'includes/abilities/crocoblock/shared/class-jet-option-writer.php',
		'includes/abilities/crocoblock/shared/class-jet-option-history.php',
		'includes/abilities/crocoblock/shared/class-jet-undo-guard.php',
		'includes/abilities/crocoblock/shared/class-jet-usage.php',
		'includes/abilities/crocoblock/shared/class-jet-secrets.php',
		'includes/abilities/crocoblock/shared/class-jet-index.php',
		'includes/abilities/crocoblock/shared/class-jet-conditions.php',
		'includes/abilities/crocoblock/shared/class-jet-plugin-api.php',
		'includes/abilities/crocoblock/shared/class-jet-dispatcher.php',
		'includes/abilities/crocoblock/jetengine/class-jetengine-api.php',
		'includes/abilities/crocoblock/jetengine/class-jetengine-rules.php',
		'includes/abilities/crocoblock/jetengine/class-jetengine-writer.php',
		'includes/abilities/crocoblock/jetengine/class-jetengine-history.php',
		'includes/abilities/crocoblock/jetengine/class-jetengine-data-api.php',
		'includes/abilities/crocoblock/jetengine/class-jetengine-field-converter.php',
		'includes/abilities/crocoblock/jetengine/class-jetengine-data-writer.php',
		'includes/abilities/crocoblock/jetengine/class-jetengine-data-history.php',
		'includes/abilities/crocoblock/smart-filters/class-smart-filters-writer.php',
		'includes/abilities/crocoblock/smart-filters/class-smart-filters-history.php',
		'includes/abilities/crocoblock/search/class-search-writer.php',
		'includes/abilities/crocoblock/search/class-search-history.php',
		'includes/abilities/crocoblock/theme-core/class-theme-core-writer.php',
		'includes/abilities/crocoblock/theme-core/class-theme-core-history.php',
		'includes/abilities/crocoblock/popup/class-popup-writer.php',
		'includes/abilities/crocoblock/popup/class-popup-history.php',
		'includes/abilities/crocoblock/menu/class-menu-writer.php',
		'includes/abilities/crocoblock/menu/class-menu-history.php',
		'includes/abilities/crocoblock/woo-builder/class-woo-builder-writer.php',
		'includes/abilities/crocoblock/woo-builder/class-woo-builder-history.php',
		'includes/abilities/crocoblock/shared/class-jet-hold.php',
		'includes/abilities/crocoblock/booking/class-booking-writer.php',
		'includes/abilities/crocoblock/booking/class-booking-history.php',
		'includes/abilities/crocoblock/appointments/class-appointments-writer.php',
		'includes/abilities/crocoblock/appointments/class-appointments-history.php',
		'includes/abilities/crocoblock/reviews/class-reviews-writer.php',
		'includes/abilities/crocoblock/reviews/class-reviews-history.php',
		// TablePress (3.19.0): History undoes from the admin History screen, outside the MCP surface.
		'includes/abilities/tablepress/class-tablepress-history.php',
		// Find and replace (3.23.0): the locked restore and History undo run from the admin History screen.
		'includes/find-replace/class-find-replace-db.php',
		'includes/find-replace/class-find-replace.php',
		'includes/find-replace/class-find-replace-history.php',
		// Link search and replace (3.23.4): the undo runs from the admin History screen.
		'includes/link-replace/class-link-rows.php',
		'includes/link-replace/class-link-followers.php',
		'includes/link-replace/class-link-history.php',
		// Enfold pages and theme options: undo needs them outside the MCP surface.
		'includes/enfold/class-enfold-native.php',
		'includes/enfold/class-enfold-document.php',
		'includes/enfold/class-enfold-trust.php',
		'includes/enfold/class-enfold-rows.php',
		'includes/enfold/class-enfold-saver.php',
		'includes/enfold/class-enfold-history.php',
		'includes/enfold/class-enfold-lifecycle.php',
		'includes/enfold/class-enfold-options.php',
		'includes/enfold/class-enfold-css.php',
		'includes/enfold/class-enfold-option-writer.php',
		// Tutor LMS (3.19.0): History undoes outside the MCP surface; the lesson guard runs on every save.
		'includes/abilities/class-captured-json.php',
		'includes/abilities/tutor/class-tutor-history.php',
		'includes/abilities/tutor/class-tutor-lesson-guard.php',
		// LifterLMS (3.19.0): History undoes outside the MCP surface.
		'includes/abilities/lifterlms/class-lifterlms-history.php',
		// The Events Calendar (3.19.0): History undoes outside the MCP surface.
		'includes/abilities/tec/class-tec-history.php',
		'includes/abilities/amelia/class-amelia-history.php',
		// FluentCRM (3.19.0): History undoes and redacts outside the MCP surface; statement capture is shared.
		'includes/abilities/class-query-capture.php',
		'includes/abilities/fluentcrm/class-fluentcrm-history.php',
		// MailPoet (3.19.0): History undoes, redacts on MailPoet's deletes and on privacy erasures, outside the MCP surface.
		'includes/abilities/mailpoet/class-mailpoet-history.php',
		// Bricks templates (3.22.0): History undoes an apply outside the Templates screen.
		'includes/admin/bricks-templates/class-bricks-template-merge.php',
		'includes/admin/bricks-templates/class-bricks-template-history.php',
	);

	/**
	 * Pro ability adapters + their exclusive infra, deferred off the boot path and
	 * loaded by load_mcp_surface() only when the MCP tool surface is needed (an MCP
	 * request, the admin Tools screen, WP-CLI, or cron) — the free surface is split
	 * the same way in EMCP_Tools_Bootstrap. Runtime-wired Pro units (block store/
	 * loader, memory infra, ai-chat, themer-pro, skill-catalog, page-snapshot-pro)
	 * stay in FILES so their front-end hooks fire on every request.
	 */
	private const MCP_FILES = array(
		'includes/abilities/ultimate-member/class-ultimate-member-integration.php',
		'includes/abilities/sitekit/class-sitekit-integration.php',
		'includes/abilities/sitekit/class-sitekit-search-console.php',
		'includes/search-console/class-sc-cache.php',
		'includes/search-console/class-sc-urls.php',
		'includes/search-console/class-sc-reports.php',
		'includes/search-console/class-sc-inspection.php',
		'includes/search-console/class-sc-sitemaps.php',
		'includes/abilities/search-console/class-search-console-abilities.php',
		'includes/class-color-contrast.php',
		'includes/class-content-extractor.php',
		'includes/class-seo-meta.php',
		'includes/class-schema-inspector.php',
		'includes/class-block-generator.php',
		'includes/abilities/class-memory-abilities.php',
		'includes/abilities/class-migrate-abilities.php',
		'includes/abilities/class-gsap-abilities.php',
		'includes/class-widget-generator.php',
		'includes/abilities/class-system-kit-abilities.php',
		'includes/abilities/class-widget-builder-abilities.php',
		'includes/abilities/class-block-builder-abilities.php',
		'includes/abilities/class-seo-abilities.php',
		'includes/abilities/class-a11y-abilities.php',
		'includes/abilities/class-woo-integration.php',
		// FunnelKit (3.19.0): the shared REST client and dispatcher load before the tools that extend them.
		'includes/abilities/funnelkit/class-funnelkit-rest.php',
		'includes/abilities/funnelkit/class-funnelkit-dispatcher.php',
		'includes/abilities/class-funnelkit-integration.php',
		'includes/abilities/funnelkit/class-funnelkit-write.php',
		'includes/abilities/funnelkit/class-funnelkit-automations.php',
		// Polylang (3.19.0): page text first (no Polylang dependency), then the adapter and the tools.
		'includes/abilities/class-op-args.php',
		'includes/page-text/class-page-text-elementor.php',
		'includes/page-text/class-page-text-blocks.php',
		'includes/page-text/class-page-text.php',
		// Find and replace (3.23.0): matching, capture, scope, plans and the two tools.
		'includes/find-replace/class-find-replace-matcher.php',
		'includes/find-replace/class-find-replace-capture.php',
		'includes/find-replace/class-find-replace-scope.php',
		'includes/find-replace/class-find-replace-plan.php',
		'includes/abilities/class-find-replace-abilities.php',
		// Link search and replace (3.23.4).
		// Enfold tools.
		'includes/enfold/class-enfold-elements.php',
		'includes/enfold/class-enfold-edits.php',
		'includes/enfold/class-enfold-page-view.php',
		'includes/abilities/class-enfold-integration.php',
		'includes/abilities/class-enfold-theme-integration.php',
		'includes/link-replace/class-link-pairs.php',
		'includes/link-replace/class-link-matcher.php',
		'includes/link-replace/class-link-serialized.php',
		'includes/link-replace/class-link-rewriter.php',
		'includes/link-replace/class-link-scope.php',
		'includes/link-replace/class-link-plan.php',
		'includes/link-replace/class-link-scanner.php',
		'includes/link-replace/class-link-writer.php',
		'includes/abilities/class-search-replace-abilities.php',
		'includes/abilities/polylang/class-polylang-api.php',
		'includes/abilities/polylang/class-polylang-copier.php',
		'includes/abilities/polylang/class-polylang-integration.php',
		// TranslatePress (3.19.0): the adapter, the preview renderer and the tools.
		'includes/abilities/translatepress/class-translatepress-api.php',
		'includes/abilities/translatepress/class-translatepress-renderer.php',
		'includes/abilities/translatepress/class-translatepress-integration.php',
		// TablePress (3.19.0): the adapter, the writer, the placer and the tools.
		'includes/abilities/tablepress/class-tablepress-api.php',
		'includes/abilities/tablepress/class-tablepress-writer.php',
		'includes/abilities/tablepress/class-tablepress-placer.php',
		'includes/abilities/tablepress/class-tablepress-integration.php',
		// Crocoblock: the JetEngine tools.
		'includes/abilities/crocoblock/jetengine/class-jetengine-integration.php',
		'includes/abilities/crocoblock/jetengine/class-jetengine-data-integration.php',
		'includes/abilities/crocoblock/smart-filters/class-smart-filters-api.php',
		'includes/abilities/crocoblock/smart-filters/class-smart-filters-integration.php',
		'includes/abilities/crocoblock/search/class-search-api.php',
		'includes/abilities/crocoblock/search/class-search-integration.php',
		'includes/abilities/crocoblock/theme-core/class-theme-core-api.php',
		'includes/abilities/crocoblock/theme-core/class-theme-core-integration.php',
		'includes/abilities/crocoblock/popup/class-popup-api.php',
		'includes/abilities/crocoblock/popup/class-popup-integration.php',
		'includes/abilities/crocoblock/menu/class-menu-api.php',
		'includes/abilities/crocoblock/menu/class-menu-integration.php',
		'includes/abilities/crocoblock/woo-builder/class-woo-builder-api.php',
		'includes/abilities/crocoblock/woo-builder/class-woo-builder-integration.php',
		'includes/abilities/crocoblock/booking/class-booking-api.php',
		'includes/abilities/crocoblock/booking/class-booking-integration.php',
		'includes/abilities/crocoblock/appointments/class-appointments-api.php',
		'includes/abilities/crocoblock/appointments/class-appointments-integration.php',
		'includes/abilities/crocoblock/reviews/class-reviews-api.php',
		'includes/abilities/crocoblock/reviews/class-reviews-integration.php',
		'includes/abilities/crocoblock/compare-wishlist/class-compare-wishlist-api.php',
		'includes/abilities/crocoblock/compare-wishlist/class-compare-wishlist-integration.php',
		'includes/abilities/crocoblock/widgets/class-widgets-api.php',
		'includes/abilities/crocoblock/widgets/class-widgets-integration.php',
		// Code Snippets (3.23.0): the tools.
		'includes/abilities/code-snippets/class-code-snippets-integration.php',
		// Tutor LMS (3.19.0): the adapter, the writer and the tools.
		'includes/abilities/tutor/class-tutor-api.php',
		'includes/abilities/tutor/class-tutor-writer.php',
		'includes/abilities/tutor/class-tutor-integration.php',
		// LifterLMS (3.19.0): the adapter, the writer and the tools.
		'includes/abilities/lifterlms/class-lifterlms-api.php',
		'includes/abilities/lifterlms/class-lifterlms-writer.php',
		'includes/abilities/lifterlms/class-lifterlms-integration.php',
		// The Events Calendar (3.19.0): the adapter, the writer and the tools.
		'includes/abilities/tec/class-tec-api.php',
		'includes/abilities/tec/class-tec-writer.php',
		'includes/abilities/tec/class-tec-integration.php',
		'includes/abilities/amelia/class-amelia-api.php',
		'includes/abilities/amelia/class-amelia-notification-rules.php',
		'includes/abilities/amelia/class-amelia-writer.php',
		'includes/abilities/amelia/class-amelia-integration.php',
		'includes/abilities/fluentcrm/class-fluentcrm-api.php',
		'includes/abilities/fluentcrm/class-fluentcrm-writer.php',
		'includes/abilities/fluentcrm/class-fluentcrm-integration.php',
		'includes/abilities/mailpoet/class-mailpoet-api.php',
		'includes/abilities/mailpoet/class-mailpoet-writer.php',
		'includes/abilities/mailpoet/class-mailpoet-integration.php',
		'includes/abilities/forms/class-gravityforms-integration.php',
		'includes/abilities/forms/class-fluentforms-integration.php',
		'includes/abilities/forms/class-ninjaforms-integration.php',
		'includes/abilities/forms/class-formidable-integration.php',
		'includes/abilities/forms/class-metform-integration.php',
		'includes/abilities/forms/class-sureforms-integration.php',
		'includes/abilities/forms/class-forminator-integration.php',
		'includes/abilities/addons/class-addon-pack-integration.php',
		'includes/abilities/addons/class-essential-addons-integration.php',
		'includes/abilities/addons/class-premium-addons-integration.php',
		'includes/abilities/addons/class-uae-integration.php',
		'includes/abilities/seo/class-rankmath-redirects.php',
		'includes/abilities/seo/class-rankmath-integration.php',
		'includes/abilities/seo/class-aioseo-integration.php',
		'includes/abilities/seo/class-seopress-integration.php',
		'includes/abilities/seo/class-seoframework-integration.php',
		'includes/abilities/seo/class-surerank-integration.php',
		'includes/blocks-catalog/class-generateblocks-catalog.php',
		'includes/abilities/class-generateblocks-integration.php',
		'includes/abilities/class-blocksy-extensions-integration.php',
		'includes/abilities/class-blocksy-content-integration.php',
		'includes/abilities/class-betheme-integration.php',
		'includes/bricks/class-bricks-tree.php',
		'includes/abilities/class-bricks-integration.php',
		'includes/avada/class-avada-tree.php',
		'includes/thrive/class-thrive-content.php',
		'includes/abilities/class-thrive-integration.php',
		'includes/divi/class-divi-tree.php',
		'includes/divi/class-divi-settings.php',
		'includes/divi/class-divi-theme-builder.php',
		'includes/abilities/class-divi-integration.php',
		'includes/abilities/class-avada-integration.php',
		'includes/abilities/class-flatsome-integration.php',
		'includes/abilities/class-flatsome-theme-integration.php',
		'includes/breakdance/class-breakdance-tree.php',
		'includes/abilities/class-breakdance-integration.php',
		'includes/oxygen/class-oxygen-conditions.php',
		'includes/oxygen/class-oxygen-design.php',
		'includes/oxygen/class-oxygen-library.php',
		'includes/oxygen/trait-oxygen-library.php',
		'includes/oxygen/class-oxygen-tree.php',
		'includes/oxygen/class-oxygen-styles.php',
		'includes/abilities/class-oxygen-integration.php',
		'includes/beaver/class-beaver-document.php',
		'includes/abilities/class-beaver-integration.php',
		'includes/abilities/class-visual-composer-integration.php',
		'includes/abilities/class-otter-integration.php',
		'includes/wpbakery/class-wpbakery-document.php',
		'includes/wpbakery/class-wpbakery-native.php',
		'includes/wpbakery/class-wpbakery-saver.php',
		'includes/wpbakery/class-wpbakery-uncode-pack.php',
		'includes/uncode/class-uncode-wireframes.php',
		'includes/abilities/class-uncode-integration.php',
		'includes/abilities/class-wpbakery-integration.php',
		'includes/kirki/class-kirki-document.php',
		'includes/abilities/class-kirki-integration.php',
		'includes/abilities/class-skill-abilities.php',
		// Runtime, not admin-only: the Brand Kits REST route calls its page helper.
		'includes/admin/class-pro-ajax.php',
	);

	/**
	 * Pro files only admin, REST, WP-CLI and cron requests use: the AI Chat engine
	 * (its routes are REST, its editor panels admin, its model refresh cron) and the
	 * admin screens' REST controllers and data classes. Loaded by load_backend(),
	 * never on a visitor's page view.
	 */
	private const BACKEND_FILES = array(
		'includes/ai-chat/class-key-crypto.php',
		'includes/ai-chat/class-ai-providers.php',
		'includes/ai-chat/class-ai-chat-provider.php',
		'includes/ai-chat/class-ai-chat-store.php',
		'includes/ai-chat/class-ai-chat-tool-groups.php',
		// Settings depends on Tool_Groups (it validates group ids against it).
		'includes/ai-chat/class-ai-chat-settings.php',
		'includes/ai-chat/class-ai-chat-prompt.php',
		'includes/ai-chat/class-ai-chat-web-fetch.php',
		'includes/ai-chat/class-ai-chat-image-reader.php',
		'includes/ai-chat/class-ai-chat-usage.php',
		'includes/ai-chat/class-ai-chat-relay.php',
		'includes/ai-chat/class-ai-chat-suggestions.php',
		'includes/ai-chat/class-ai-chat-controller.php',
		// Bricks templates (3.22.0): image import and the importer, used by the Templates apply route.
		'includes/admin/bricks-templates/class-bricks-template-assets.php',
		'includes/admin/bricks-templates/class-bricks-template-importer.php',
		// Admin screens served over REST (3.18.0 redesign).
		'includes/admin/data/class-admin-templates-data.php',
		'includes/admin/rest/class-admin-rest-templates.php',
		'includes/admin/data/class-admin-backup-data.php',
		'includes/admin/rest/class-admin-rest-backup.php',
		'includes/admin/rest/class-admin-rest-search-console.php',
		'includes/admin/data/class-admin-skills-data.php',
		'includes/admin/data/class-admin-custom-skills-data.php',
		'includes/admin/rest/class-admin-rest-skills.php',
		'includes/admin/data/class-admin-memory-data.php',
		'includes/admin/rest/class-admin-rest-memory.php',
		'includes/admin/data/class-admin-ai-chat-data.php',
		'includes/admin/data/class-admin-sandbox-export-data.php',
		'includes/admin/rest/class-admin-rest-sandbox-export.php',
	);

	/** Pro admin class files, in load order. Relative to the Pro root. */
	private const ADMIN_FILES = array(
		'includes/ai-chat/class-ai-chat-page.php',
		'includes/ai-chat/class-elementor-editor.php',
		'includes/ai-chat/class-gutenberg-editor.php',
		'includes/admin/class-pro-prompts.php',
		'includes/admin/class-pro-templates.php',
		'includes/admin/class-pro-usage.php',
		'includes/admin/class-pro-skills.php',
	);

	/**
	 * Resolve a Pro-relative path against the two candidate roots (build root
	 * first so an overlaid premium build wins).
	 *
	 * @param string $rel Path relative to the Pro root.
	 * @return string Absolute path, or '' when the file exists in neither root.
	 */
	public static function path( string $rel ): string {
		foreach ( array( EMCP_TOOLS_DIR . $rel, EMCP_TOOLS_DIR . 'pro/' . $rel ) as $candidate ) {
			if ( is_readable( $candidate ) ) {
				return $candidate;
			}
		}
		return '';
	}

	/**
	 * URL twin of path() — for enqueuing Pro assets (ai-chat.js/css).
	 * Uses EMCP_TOOLS_URL (emcp-tools.php); there is no EMCP_TOOLS_FILE constant.
	 *
	 * @param string $rel Path relative to the Pro root.
	 * @return string Asset URL, or '' when the asset exists in neither root.
	 */
	public static function url( string $rel ): string {
		if ( is_readable( EMCP_TOOLS_DIR . $rel ) ) {
			return EMCP_TOOLS_URL . $rel;
		}
		if ( is_readable( EMCP_TOOLS_DIR . 'pro/' . $rel ) ) {
			return EMCP_TOOLS_URL . 'pro/' . $rel;
		}
		return '';
	}

	/**
	 * Cache-busting version for a Pro asset: its modification time.
	 *
	 * Keyed on the file, not on EMCP_TOOLS_VERSION, so an edited asset is picked
	 * up without a version bump. Previously this fell back to the plugin version
	 * unless WP_DEBUG was on, which meant an unreleased JS/CSS change was served
	 * from the browser cache on any non-debug install — including a dev site.
	 *
	 * On a released install the mtime is the install/extract time and still
	 * changes on every update, so this is also correct in production.
	 *
	 * @since 3.2.0
	 * @param string $rel Path relative to the Pro root.
	 * @return string Version string.
	 */
	public static function asset_version( string $rel ): string {
		$path = self::path( $rel );
		if ( '' !== $path ) {
			$mtime = @filemtime( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Falls back below.
			if ( $mtime ) {
				return (string) $mtime;
			}
		}
		return EMCP_TOOLS_VERSION;
	}

	/** True when the private Pro overlay is present (either root). */
	public static function is_present(): bool {
		return '' !== self::path( 'includes/ai-chat/class-ai-chat-controller.php' );
	}

	/** require_once each Pro runtime file that exists (dual-root). */
	public static function load_runtime(): void {
		$map = self::path( 'includes/class-map-pro.php' );
		if ( '' !== $map && EMCP_Tools_Autoloader::on_demand() && EMCP_Tools_Autoloader::add_map( $map, dirname( $map, 2 ) . '/' ) ) {
			return;
		}
		foreach ( self::FILES as $rel ) {
			$path = self::path( $rel );
			if ( '' !== $path ) {
				require_once $path;
			}
		}
	}

	/** require_once each deferred Pro MCP-surface file that exists (dual-root). */
	public static function load_mcp_surface(): void {
		foreach ( self::MCP_FILES as $rel ) {
			$path = self::path( $rel );
			if ( '' !== $path ) {
				require_once $path;
			}
		}
	}

	/** require_once each Pro backend file that exists (dual-root). */
	public static function load_backend(): void {
		foreach ( self::BACKEND_FILES as $rel ) {
			$path = self::path( $rel );
			if ( '' !== $path ) {
				require_once $path;
			}
		}
	}

	/** require_once each Pro admin file that exists (dual-root). */
	public static function load_admin(): void {
		foreach ( self::ADMIN_FILES as $rel ) {
			$path = self::path( $rel );
			if ( '' !== $path ) {
				require_once $path;
			}
		}
	}

	/** Wire Pro runtime hooks, each guarded by class_exists. */
	/**
	 * emcp_tools_funnelkit_job_status: hand the job to the FunnelKit write tool when the MCP surface
	 * has loaded it (admin, WP-CLI, cron and REST requests); otherwise leave the status unknown.
	 *
	 * @param mixed $status Status so far (null when unknown).
	 * @param array $job    The stored job.
	 * @return mixed
	 */
	public static function funnelkit_job_status( $status, $job ) {
		if ( ! class_exists( 'EMCP_Tools_FunnelKit_Write' ) ) {
			// Only the files the write tool needs, in dependency order (all in MCP_FILES).
			foreach ( array( 'includes/abilities/funnelkit/class-funnelkit-rest.php', 'includes/abilities/funnelkit/class-funnelkit-dispatcher.php', 'includes/abilities/class-funnelkit-integration.php', 'includes/abilities/funnelkit/class-funnelkit-write.php' ) as $rel ) {
				$path = self::path( $rel );
				if ( '' !== $path ) {
					require_once $path;
				}
			}
		}
		return class_exists( 'EMCP_Tools_FunnelKit_Write' ) ? EMCP_Tools_FunnelKit_Write::job_status( $status, (array) $job ) : $status;
	}

	/**
	 * Clear AIOSEO's in-memory query cache after History restored aioseo_posts rows.
	 *
	 * @since 3.20.0
	 * @param string $table Table name.
	 */
	public static function aioseo_rows_restored( $table ): void {
		if ( ! function_exists( 'aioseo' ) || 'aioseo_posts' !== substr( (string) $table, -12 ) ) {
			return;
		}
		$core = aioseo()->core ?? null;
		if ( is_object( $core ) && isset( $core->db ) && method_exists( $core->db, 'bustCache' ) ) {
			$core->db->bustCache( 'aioseo_posts' );
		}
	}

	public static function rankmath_rows_restored( $table, $rb = array() ): void {
		if ( 'rank_math_redirections' !== substr( (string) $table, -22 ) || ! class_exists( '\RankMath\Redirections\Cache' ) ) {
			return;
		}
		$ids = array();
		foreach ( (array) ( $rb['keys'] ?? array() ) as $key ) {
			if ( isset( $key['id'] ) ) {
				$ids[] = (int) $key['id'];
			}
		}
		if ( $ids ) {
			\RankMath\Redirections\Cache::purge( $ids );
		}
	}

	public static function wire_runtime_hooks(): void {
		if ( class_exists( 'EMCP_Tools_Schema_Head' ) ) { EMCP_Tools_Schema_Head::boot(); }
		EMCP_Tools_Undo_Handlers::add(
			'EMCP_Tools_Sitekit_Search_Console_Api',
			array(
				array( 'added_user_meta', 'on_meta', 10, 3 ),
				array( 'deleted_user_meta', 'on_meta', 10, 3 ),
				array( 'updated_user_meta', 'on_meta_updated', 10, 3 ),
			)
		);
		EMCP_Tools_Undo_Handlers::add(
			'EMCP_Tools_Flatsome_Writer',
			array(
				array( 'rest_pre_dispatch', 'rest_guard', -1000, 3 ),
				array( 'rest_request_before_callbacks', 'rest_guard', PHP_INT_MAX, 3 ),
				array( 'rest_request_after_callbacks', 'rest_release', PHP_INT_MAX, 1 ),
				array( 'rest_post_dispatch', 'rest_release', PHP_INT_MAX, 1 ),
				array( 'wp_insert_post_empty_content', 'post_guard', -1000, 2 ),
				array( 'pre_delete_post', 'delete_guard', -1000, 3 ),
				array( 'pre_trash_post', 'delete_guard', -1000, 3 ),
				array( 'add_post_metadata', 'meta_guard', -1000, 3 ),
				array( 'update_post_metadata', 'meta_guard', -1000, 3 ),
				array( 'delete_post_metadata', 'meta_guard', -1000, 3 ),
				array( 'pre_comment_approved', 'comment_guard', -1000, 2 ),
				array( 'wp_update_comment_data', 'comment_update_guard', -1000, 2 ),
			)
		);
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_WPBakery_History' );
		if ( class_exists( 'EMCP_Tools_Uncode_Wireframes_Import' ) ) { EMCP_Tools_Uncode_Wireframes_Import::wire(); }
		if ( class_exists( 'EMCP_Tools_Uncode_Receipts' ) && 'uncode' === get_template() ) { EMCP_Tools_Uncode_Receipts::boot(); }
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_Uncode_History' );
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_Ultimate_Member_Writer' );
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_Bricks_Template_History', array( array( 'emcp_tools_template_image_sizes', 'generate_image_sizes', 10, 1 ) ) );
		// AI Chat runtime wiring now lives in EMCP_Tools_AI_Chat_Module::register(),
		// booted by the modules registry only when the module is active.

		// All in One SEO (3.20.0): AIOSEO keeps query results in memory for the request, so after
		// History puts aioseo_posts rows back its cache is cleared, or AIOSEO reads the old values.
		add_action( 'emcp_tools_db_rows_restored', array( __CLASS__, 'aioseo_rows_restored' ) );
		// Rank Math (3.22.0): after History puts redirect rows back, drop Rank Math's cached
		// source lookups for them so requests match the restored rows.
		add_action( 'emcp_tools_db_rows_restored', array( __CLASS__, 'rankmath_rows_restored' ), 10, 2 );

		// FunnelKit History (3.19.0): undo handlers and the import-job cron on every request, since an
		// undo runs in a later admin or MCP request. History is runtime; the write tool is in the
		// deferred MCP surface (loaded after this runs), so a proxy answers the job-status filter.
		if ( EMCP_Tools_Autoloader::has( 'EMCP_Tools_FunnelKit_History' ) ) {
			EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_FunnelKit_History', array( array( 'emcp_tools_funnelkit_jobs', 'run_jobs', 10, 1 ) ) );
			add_filter( 'emcp_tools_funnelkit_job_status', array( __CLASS__, 'funnelkit_job_status' ), 10, 2 );
		}

		// Page text and Polylang History (3.19.0): undo handlers on every request; the sync guard
		// wraps page-text writes and does nothing while Polylang is inactive.
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_Page_Text_History' );
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_Polylang_History' );
		// Find and replace History (3.23.0): undo from the admin History screen and WP-CLI.
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_Find_Replace_History' );
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_Link_History' );
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_Enfold_History' );
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_Enfold_Option_Writer' );
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_Polylang_Sync_Guard' );

		// TranslatePress (3.19.0): string and settings undo on every request, and the render guard
		// for EMCP's own preview renders (it does nothing without the X-EMCP-Render header).
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_TranslatePress_History' );
		if ( class_exists( 'EMCP_Tools_TranslatePress_Render_Guard' ) ) {
			EMCP_Tools_TranslatePress_Render_Guard::boot();
		}

		// TablePress (3.19.0): table, id and custom CSS undo on every request.
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_TablePress_History' );
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_Code_Snippets_History' );
		// Crocoblock: single-key Jet settings undo on every request.
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_Jet_Option_History' );
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_JetEngine_History' );
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_JetEngine_Data_History' );
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_Smart_Filters_History', array( array( 'pre_update_option_jet-smart-filters-settings', 'drop_settings_cache', PHP_INT_MIN, 1 ) ) );
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_Search_History' );
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_Theme_Core_History', array( array( 'pre_update_option_jet_theme_core_settings', 'drop_settings_cache', PHP_INT_MIN, 1 ) ) );
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_Popup_History' );
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_Menu_History' );
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_Woo_Builder_History' );
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_Booking_History' );
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_Appointments_History' );
		// Its boot() also schedules the sweep, but only in wp-admin and cron, where nothing waits.
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_Reviews_History', array( array( 'emcp_tools_jet_review_copies_sweep', 'sweep', 10, 1 ) ) );
		// Its copies folder joins the weekly web check (by name: loads only when the check runs).
		if ( EMCP_Tools_Autoloader::has( 'EMCP_Tools_Reviews_History' ) ) {
			add_filter( 'emcp_tools_web_checked_folders', array( 'EMCP_Tools_Reviews_History', 'web_check_folder' ) );
		}

		// Tutor LMS (3.19.0): course, content, quiz and enrolment undo, and the lesson guard (D10),
		// on every request. The guard acts only while an EMCP tool runs.
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_Tutor_History' );
		if ( class_exists( 'EMCP_Tools_Tutor_Lesson_Guard' ) ) {
			EMCP_Tools_Tutor_Lesson_Guard::boot();
		}

		// LifterLMS (3.19.0): course, content, quiz, plan and enrolment undo on every request.
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_LifterLMS_History' );

		// The Events Calendar (3.19.0): event, venue, organizer and category undo on every request.
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_TEC_History' );

		// Amelia (3.19.0): catalog, people, appointment, event and attendee undo on every request.
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_Amelia_History' );

		// FluentCRM (3.19.0): undo on every request, and erasure in FluentCRM's admin redacts History.
		EMCP_Tools_Undo_Handlers::add( 'EMCP_Tools_FluentCRM_History', array( array( 'fluentcrm_before_subscribers_deleted', 'on_contacts_deleted', 10, 1 ) ) );

		// MailPoet (3.19.0): undo on every request; MailPoet's deletes and WordPress privacy erasures redact History.
		EMCP_Tools_Undo_Handlers::add(
			'EMCP_Tools_MailPoet_History',
			array(
				array( 'mailpoet_subscriber_deleted', 'on_deleted', 10, 1 ),
				array( 'mailpoet_multiple_subscribers_deleted', 'on_deleted', 10, 1 ),
				array( 'wp_privacy_personal_data_erasers', 'wrap_erasers', PHP_INT_MAX - 1, 1 ),
			)
		);

		// EMCP Themer Pro power-ups: attach granular matchers, priority ranking,
		// unlimited quota, and granular selectors to the free seams (license-gated).
		if ( class_exists( 'EMCP_Tools_Themer_Pro' ) ) {
			EMCP_Tools_Themer_Pro::init();
		}

		// Agent-facing skills (read-side): hook the discovery-context catalog.
		if ( class_exists( 'EMCP_Tools_Skill_Catalog' ) ) {
			EMCP_Tools_Skill_Catalog::init();
		}
		// Custom skills written on Skills > Custom skills join that catalog.
		if ( class_exists( 'EMCP_Tools_Custom_Skills' ) ) {
			EMCP_Tools_Custom_Skills::init();
		}

		// Page-snapshot Pro sections (a11y + deep seo) attach to the free seam.
		if ( class_exists( 'EMCP_Tools_Page_Snapshot_Pro' ) ) {
			EMCP_Tools_Page_Snapshot_Pro::init();
		}
	}

	/** Wire the Pro backend units (see BACKEND_FILES), each guarded by class_exists. */
	public static function wire_backend_hooks(): void {
		// Templates screen REST (3.18.0 redesign): served on REST requests.
		if ( class_exists( 'EMCP_Tools_Admin_REST_Templates' ) ) {
			( new EMCP_Tools_Admin_REST_Templates() )->register();
		}

		// Backup & Migrate screen REST (3.18.0 redesign, spec 8.20).
		if ( class_exists( 'EMCP_Tools_Admin_REST_Backup' ) ) {
			( new EMCP_Tools_Admin_REST_Backup() )->register();
		}

		// Search Console card on the Connection screen, and Google's redirect (#219).
		if ( class_exists( 'EMCP_Tools_Admin_REST_Search_Console' ) ) {
			( new EMCP_Tools_Admin_REST_Search_Console() )->register();
		}

		// Agent Skills screen REST (3.18.0 redesign).
		if ( class_exists( 'EMCP_Tools_Admin_REST_Skills' ) ) {
			( new EMCP_Tools_Admin_REST_Skills() )->register();
		}

		// Project Memory screen REST (3.18.0 redesign).
		if ( class_exists( 'EMCP_Tools_Admin_REST_Memory' ) ) {
			( new EMCP_Tools_Admin_REST_Memory() )->register();
		}

		// Sandbox Export as plugin screen REST (3.18.0 redesign).
		if ( class_exists( 'EMCP_Tools_Admin_REST_Sandbox_Export' ) ) {
			( new EMCP_Tools_Admin_REST_Sandbox_Export() )->register();
		}

		// Template titles in the command palette (3.18.0 redesign).
		if ( class_exists( 'EMCP_Tools_Admin_Templates_Data' ) ) {
			EMCP_Tools_Admin_Templates_Data::hook_palette();
		}

		// A REST request the boot-time check missed loads the backend on rest_api_init,
		// after the modules booted on init without the AI Chat classes; wire it now.
		if ( did_action( 'init' ) && class_exists( 'EMCP_Tools_Modules_Registry' ) ) {
			$ai_chat = EMCP_Tools_Modules_Registry::instance()->get( 'ai-chat' );
			if ( $ai_chat && $ai_chat->is_active() && $ai_chat->is_available() ) {
				$ai_chat->register();
			}
		}
	}

	/** Wire Pro admin hooks, each guarded by class_exists. */
	public static function wire_admin_hooks(): void {
		// AI Chat admin page + Elementor editor are wired by the AI Chat module.
		if ( ! function_exists( 'emcp_tools_fs' ) ) {
			return;
		}
		if ( class_exists( 'EMCP_Tools_Pro_Prompts' ) && method_exists( 'EMCP_Tools_Pro_Prompts', 'register_download' ) ) {
			EMCP_Tools_Pro_Prompts::register_download();
		}
		if ( class_exists( 'EMCP_Tools_Pro_Skills' ) ) {
			( new EMCP_Tools_Pro_Skills() )->init();
		}
	}

	/**
	 * Let Pro register its modules into the shared registry. No-op today (no Pro
	 * modules yet); the private overlay will instantiate + register them here,
	 * each guarded by class_exists, when the first Pro module lands.
	 *
	 * @param EMCP_Tools_Modules_Registry $registry The shared registry.
	 */
	public static function register_modules( EMCP_Tools_Modules_Registry $registry ): void {
		$path = self::path( 'includes/modules/class-ai-chat-module.php' );
		if ( '' !== $path ) {
			require_once $path;
			if ( class_exists( 'EMCP_Tools_AI_Chat_Module' ) ) {
				$registry->register( new EMCP_Tools_AI_Chat_Module() );
			}
		}

		$memory_path = self::path( 'includes/modules/class-memory-module.php' );
		if ( '' !== $memory_path ) {
			require_once $memory_path;
			if ( class_exists( 'EMCP_Tools_Memory_Module' ) ) {
				$registry->register( new EMCP_Tools_Memory_Module() );
			}
		}

		$telemetry_path = self::path( 'includes/modules/class-telemetry-module.php' );
		if ( '' !== $telemetry_path ) {
			require_once $telemetry_path;
			if ( class_exists( 'EMCP_Tools_Telemetry_Module' ) ) {
				$registry->register( new EMCP_Tools_Telemetry_Module() );
			}
		}

		$migrate_path = self::path( 'includes/modules/class-migrate-module.php' );
		if ( '' !== $migrate_path ) {
			require_once $migrate_path;
			if ( class_exists( 'EMCP_Tools_Migrate_Module' ) ) {
				$registry->register( new EMCP_Tools_Migrate_Module() );
			}
		}

		$gsap_path = self::path( 'includes/modules/class-gsap-module.php' );
		if ( '' !== $gsap_path && class_exists( 'EMCP_Tools_GSAP_Assets' ) ) {
			require_once $gsap_path;
			if ( class_exists( 'EMCP_Tools_GSAP_Module' ) ) {
				$registry->register( new EMCP_Tools_GSAP_Module() );
			}
		}

		$export_path = self::path( 'includes/modules/class-plugin-export-module.php' );
		if ( '' !== $export_path ) {
			require_once $export_path;
			if ( class_exists( 'EMCP_Tools_Plugin_Export_Module' ) ) {
				$registry->register( new EMCP_Tools_Plugin_Export_Module() );
			}
		}
	}
}
