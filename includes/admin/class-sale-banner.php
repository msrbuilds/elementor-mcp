<?php
/**
 * Winter Sale 2026 strip, the one above the header of emcptools.com.
 *
 * Shown at the top of every EMCP screen while EMCP_Tools_Sale::active(), and by
 * EMCP_Tools_Upgrade_Notice on the other admin screens of an unlicensed site.
 * Markup and colours follow the website's WinterBanner.astro. Dismissed per
 * user, and it makes no remote requests.
 *
 * @package EMCP_Tools
 * @since   3.23.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-sale.php';

/**
 * Seasonal sale strip shown on EMCP admin screens.
 */
class EMCP_Tools_Sale_Banner {

	/** User meta recording when this user dismissed this sale's strip. */
	const META_KEY = 'emcp_tools_winter2026_notice_dismissed';

	const NONCE_ACTION = 'emcp_tools_dismiss_sale_banner';

	public function init(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_on_own_screens' ) );
		add_action( 'wp_ajax_emcp_tools_dismiss_sale_banner', array( $this, 'ajax_dismiss' ) );
	}

	/**
	 * Whether the current user dismissed the strip.
	 */
	public static function dismissed(): bool {
		return (bool) get_user_meta( get_current_user_id(), self::META_KEY, true );
	}

	/**
	 * Pure decision: administrators only, while the sale runs, until dismissed.
	 *
	 * @param bool     $can       Whether the user can manage options.
	 * @param bool     $dismissed Whether the user dismissed the strip.
	 * @param int|null $now       Unix time; defaults to now.
	 */
	public static function visible( bool $can, bool $dismissed, ?int $now = null ): bool {
		return $can && ! $dismissed && EMCP_Tools_Sale::active( $now );
	}

	private static function should_show(): bool {
		return self::visible( current_user_can( 'manage_options' ), self::dismissed() );
	}

	/** Style and script for the strip inside the EMCP frame. */
	public function enqueue_on_own_screens(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 0 === strpos( $page, 'emcp-tools' ) && self::should_show() ) {
			self::enqueue_assets();
		}
	}

	public static function enqueue_assets(): void {
		wp_enqueue_style( 'emcp-tools-sale-banner', EMCP_TOOLS_URL . 'assets/css/sale-banner.css', array(), EMCP_TOOLS_VERSION );
		wp_enqueue_script( 'emcp-tools-sale-banner', EMCP_TOOLS_URL . 'assets/js/sale-banner.js', array(), EMCP_TOOLS_VERSION, true );
	}

	/** Prints the strip at the top of the EMCP frame, when it applies. */
	public static function render_in_frame(): void {
		if ( self::should_show() ) {
			self::render();
		}
	}

	/**
	 * Days, hours, minutes and seconds left, two digits each.
	 *
	 * @param int $now Unix time.
	 * @return array<string,string>
	 */
	public static function time_left( int $now ): array {
		$left = max( 0, EMCP_Tools_Sale::END - $now );
		return array_map(
			static function ( $n ) {
				return str_pad( (string) $n, 2, '0', STR_PAD_LEFT );
			},
			array(
				'd' => intdiv( $left, 86400 ),
				'h' => intdiv( $left % 86400, 3600 ),
				'm' => intdiv( $left % 3600, 60 ),
				's' => $left % 60,
			)
		);
	}

	/** The strip across the EMCP frame. */
	public static function render(): void {
		?>
		<div class="emcp-winter" data-emcp-nonce="<?php echo esc_attr( wp_create_nonce( self::NONCE_ACTION ) ); ?>" data-emcp-end="<?php echo esc_attr( (string) EMCP_Tools_Sale::END ); ?>" role="region" aria-label="<?php esc_attr_e( 'Winter sale', 'emcp-tools' ); ?>">
			<?php self::hills(); ?>
			<a class="emcp-winter__link" href="<?php echo esc_url( EMCP_Tools_Sale::URL ); ?>" target="_blank" rel="noopener noreferrer">
				<span class="emcp-winter__row">
					<span class="emcp-winter__name">
						<?php self::snowflake(); ?>
						<?php esc_html_e( 'Winter Sale', 'emcp-tools' ); ?>
					</span>
					<span class="emcp-winter__offer">
						<strong>
							<?php
							/* translators: %d: discount percentage. */
							echo esc_html( sprintf( __( '%d%% off', 'emcp-tools' ), EMCP_Tools_Sale::PERCENT ) );
							?>
						</strong>
						<span><?php esc_html_e( 'Plugin & Cloud', 'emcp-tools' ); ?></span>
					</span>
				</span>
				<span class="emcp-winter__row">
					<span class="emcp-winter__clock">
						<span class="emcp-winter__ends"><?php esc_html_e( 'Ends in', 'emcp-tools' ); ?></span>
						<?php self::timer(); ?>
					</span>
					<span class="emcp-winter__cta"><?php esc_html_e( 'View deals', 'emcp-tools' ); ?> <span aria-hidden="true">&rarr;</span></span>
				</span>
				<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'emcp-tools' ); ?></span>
			</a>
			<?php self::dismiss_button(); ?>
		</div>
		<?php
	}

	/**
	 * The card between the notices of WordPress's own screens, the size of the
	 * upgrade banner it stands in for, with what is on sale.
	 */
	public static function render_card(): void {
		$features = array(
			array( __( 'AI Chat in your editor', 'emcp-tools' ), __( 'build and edit pages by chatting', 'emcp-tools' ) ),
			array( __( 'Works with your plugins', 'emcp-tools' ), __( 'WooCommerce, ACF, SEO, forms and page builders', 'emcp-tools' ) ),
			array( __( 'Widget and Block Builder', 'emcp-tools' ), __( 'custom widgets and blocks from a prompt', 'emcp-tools' ) ),
			array( __( 'Templates and 100 prompts', 'emcp-tools' ), __( 'ready designs for pages and whole sites', 'emcp-tools' ) ),
			array( __( 'Backup and migration', 'emcp-tools' ), __( 'scheduled backups, push to your live site', 'emcp-tools' ) ),
			array( __( 'EMCP Cloud', 'emcp-tools' ), __( 'all your sites in one AI connection, with uptime checks', 'emcp-tools' ) ),
		);
		?>
		<div class="emcp-winter emcp-winter--card" data-emcp-nonce="<?php echo esc_attr( wp_create_nonce( self::NONCE_ACTION ) ); ?>" data-emcp-end="<?php echo esc_attr( (string) EMCP_Tools_Sale::END ); ?>" role="region" aria-label="<?php esc_attr_e( 'Winter sale', 'emcp-tools' ); ?>">
			<?php self::hills(); ?>
			<div class="emcp-winter__card">
				<div class="emcp-winter__lede">
					<span class="emcp-winter__label"><?php self::snowflake(); ?> <?php esc_html_e( 'Winter Sale 2026', 'emcp-tools' ); ?></span>
					<h2 class="emcp-winter__title">
						<?php
						/* translators: %d: discount percentage. */
						echo esc_html( sprintf( __( '%d%% off EMCP Tools Pro and EMCP Cloud', 'emcp-tools' ), EMCP_Tools_Sale::PERCENT ) );
						?>
					</h2>
					<p class="emcp-winter__text">
						<?php esc_html_e( 'Save on every paid plan, lifetime deals included.', 'emcp-tools' ); ?>
						<?php
						/* translators: %s: coupon code. */
						echo wp_kses( sprintf( __( 'Code %s is applied for you at checkout.', 'emcp-tools' ), '<strong>' . EMCP_Tools_Sale::COUPON . '</strong>' ), array( 'strong' => array() ) );
						?>
					</p>
					<div class="emcp-winter__actions">
						<a class="emcp-winter__cta" href="<?php echo esc_url( EMCP_Tools_Sale::URL ); ?>" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'View deals', 'emcp-tools' ); ?> <span aria-hidden="true">&rarr;</span>
							<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'emcp-tools' ); ?></span>
						</a>
						<span class="emcp-winter__clock">
							<span class="emcp-winter__ends"><?php esc_html_e( 'Ends in', 'emcp-tools' ); ?></span>
							<?php self::timer(); ?>
						</span>
					</div>
				</div>
				<ul class="emcp-winter__features">
					<?php foreach ( $features as $feature ) : ?>
					<li>
						<span class="emcp-winter__check" aria-hidden="true">&#10003;</span>
						<span><strong><?php echo esc_html( $feature[0] ); ?></strong> <span><?php echo esc_html( $feature[1] ); ?></span></span>
					</li>
					<?php endforeach; ?>
				</ul>
			</div>
			<?php self::dismiss_button(); ?>
		</div>
		<?php
	}

	/** Mountains in both corners. */
	private static function hills(): void {
		?>
			<?php foreach ( array( 'left', 'right' ) as $side ) : ?>
			<svg class="emcp-winter__hills emcp-winter__hills--<?php echo esc_attr( $side ); ?>" viewBox="0 0 180 60" aria-hidden="true" focusable="false">
				<path fill="#7779e5" d="M0 18 25 38 58 9 88 42 108 29 145 60H0Z"/>
				<path fill="#dcdfff" d="M32 32 58 9 80 33 61 22 64 30 56 20 45 31 49 23Z"/>
				<path fill="#34338f" d="M0 28 43 49 81 38 160 60H0Z"/>
				<path fill="#211d68" d="M0 51 40 56 79 50 180 60H0ZM14 54l9-16-5 2 7-14-4 2 6-16 7 16-4-2 7 14-5-2 9 16ZM80 54l8-13-4 2 6-11-3 1 5-13 6 13-3-1 5 11-4-2 8 13Z"/>
				<path fill="#fff" d="M118 10l1.5 5 4.5 1-4.5 1-1.5 5-1.5-5-4.5-1 4.5-1Z"/>
			</svg>
			<?php endforeach; ?>
		<?php
	}

	private static function snowflake(): void {
		?>
			<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="1.5" aria-hidden="true" focusable="false">
				<?php foreach ( array( 0, 60, 120, 180, 240, 300 ) as $angle ) : ?>
				<path transform="rotate(<?php echo (int) $angle; ?> 12 12)" d="M12 12V1M9 3l3 3 3-3"/>
				<?php endforeach; ?>
			</svg>
		<?php
	}

	/** The countdown; sale-banner.js keeps it running. */
	private static function timer(): void {
		$units = array(
			/* translators: short for days, in a countdown. */
			'd' => __( 'd', 'emcp-tools' ),
			/* translators: short for hours, in a countdown. */
			'h' => __( 'h', 'emcp-tools' ),
			/* translators: short for minutes, in a countdown. */
			'm' => __( 'm', 'emcp-tools' ),
			/* translators: short for seconds, in a countdown. */
			's' => __( 's', 'emcp-tools' ),
		);
		$left  = self::time_left( time() );
		?>
			<span class="emcp-winter__timer" role="timer" aria-label="<?php esc_attr_e( 'Time left in the winter sale', 'emcp-tools' ); ?>">
				<?php foreach ( $units as $key => $label ) : ?>
				<span class="emcp-winter__unit"><strong data-emcp-t="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $left[ $key ] ); ?></strong><small><?php echo esc_html( $label ); ?></small></span>
				<?php endforeach; ?>
			</span>
		<?php
	}

	private static function dismiss_button(): void {
		?>
			<button type="button" class="emcp-winter__dismiss" aria-label="<?php esc_attr_e( 'Dismiss this notice', 'emcp-tools' ); ?>">
				<svg viewBox="0 0 20 20" width="12" height="12" aria-hidden="true" focusable="false"><path d="M4 4l12 12M16 4L4 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
			</button>
		<?php
	}

	/** AJAX: record that the current user dismissed the strip. */
	public function ajax_dismiss(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		update_user_meta( get_current_user_id(), self::META_KEY, time() );
		wp_send_json_success();
	}
}
