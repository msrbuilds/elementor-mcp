<?php
/**
 * The admin frame (spec 5.1). Included by EMCP_Tools_Admin::render_page()
 * with $this and $active_tab in scope.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
$emcp_view      = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
$emcp_nav       = $this->nav();
$emcp_current   = $emcp_nav->current( $active_tab, $emcp_view );
$emcp_screen    = EMCP_Tools_Admin_Screens::screen_for_tab( $active_tab, null, $emcp_view );
$emcp_user      = wp_get_current_user();
$emcp_premium   = function_exists( 'emcp_tools_fs' ) && emcp_tools_fs()->can_use_premium_code();
$emcp_unread    = class_exists( 'EMCP_Tools_Notifications' ) ? EMCP_Tools_Notifications::unread_count( (int) $emcp_user->ID ) : 0;
$emcp_status    = ( new EMCP_Tools_Admin_Bar() )->status();
$emcp_collapsed = EMCP_Tools_Admin_Frame::sidebar_collapsed(
	(int) $emcp_user->ID,
	isset( $_COOKIE[ EMCP_Tools_Admin_Frame::SIDEBAR_COOKIE ] ) ? sanitize_key( wp_unslash( $_COOKIE[ EMCP_Tools_Admin_Frame::SIDEBAR_COOKIE ] ) ) : null
);
$emcp_closed    = EMCP_Tools_Admin_Frame::closed_groups(
	(int) $emcp_user->ID,
	isset( $_COOKIE[ EMCP_Tools_Admin_Frame::GROUPS_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ EMCP_Tools_Admin_Frame::GROUPS_COOKIE ] ) ) : null
);
?>
<div class="wrap emcp-app eui-frame<?php echo $emcp_collapsed ? ' is-collapsed' : ''; ?>">
	<?php
	EMCP_Tools_Sale_Banner::render_in_frame();
	// Every Frame method returns markup assembled from escaped parts.
	echo EMCP_Tools_Admin_Frame::promo( EMCP_Tools_Admin_Frame::announcements( ! $emcp_premium ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	?>
	<div class="eui-frame__layout">
		<?php echo EMCP_Tools_Admin_Frame::sidebar( $emcp_nav, $active_tab, EMCP_TOOLS_VERSION, $emcp_premium, $emcp_closed ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<div class="eui-frame__main">
			<?php echo EMCP_Tools_Admin_Frame::topbar( $emcp_current['crumbs'], $emcp_status, (int) $emcp_unread, EMCP_Tools_Admin_Frame::user_summary( $emcp_user ), $emcp_nav->topbar_links(), $emcp_collapsed, EMCP_Tools_Admin_Frame::cloud_status( class_exists( 'EMCP_Tools_Cloud_Module' ) && class_exists( 'EMCP_Tools_Cloud' ) && EMCP_Tools_Cloud_Module::is_enabled(), class_exists( 'EMCP_Tools_Cloud' ) ? EMCP_Tools_Cloud::status() : array() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<div class="eui-frame__content" id="emcp-main">
				<?php // Core moves admin notices to just after this marker. ?>
				<hr class="wp-header-end">
				<?php if ( EMCP_Tools_Activity_Stats::claim_review_notice( $active_tab ) ) : ?>
					<div class="notice notice-info is-dismissible" id="emcp-review-notice">
						<p>
							<?php esc_html_e( 'Have you also used EMCP Lite? Share your experience with the WordPress.org edition.', 'emcp-tools' ); ?>
							<a href="<?php echo esc_url( 'https://wordpress.org/support/plugin/emcp-lite/reviews/#new-post' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Review EMCP Lite on WordPress.org', 'emcp-tools' ); ?></a>
						</p>
					</div>
				<?php endif; ?>
				<?php if ( 'management' === $active_tab ) : ?>
					<?php EMCP_Tools_Management_Access_Admin::render(); ?>
				<?php elseif ( null !== $emcp_screen ) : ?>
					<?php
					echo EMCP_Tools_Admin_Frame::screen_container( $emcp_screen ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					$emcp_fallback_js = EMCP_Tools_Admin_Frame::fallback_script();
					if ( '' !== $emcp_fallback_js ) {
						wp_print_inline_script_tag( $emcp_fallback_js );
					}
					?>
				<?php else : ?>
					<?php echo EMCP_Tools_Admin_Frame::unavailable(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts. ?>
				<?php endif; ?>
			</div>
		</div>
	</div>
	<div id="emcp-shell-root"></div>
</div>
