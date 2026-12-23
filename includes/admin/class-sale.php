<?php
/**
 * Time-boxed sale (Winter Sale 2026).
 *
 * EMCP_Tools_Sale_Banner shows its strip between START and END and nothing
 * afterwards, so nothing needs reverting by hand. Dates and discount match the
 * website's src/data/winter-sale.ts.
 *
 * @package EMCP_Tools
 * @since   3.22.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'EMCP_Tools_Sale' ) ) {

	/**
	 * Dates and state of the time-limited sale.
	 */
	class EMCP_Tools_Sale {

		/** 2026-12-01T00:00:00Z. */
		const START = 1796083200;

		/** 2027-01-01T00:00:00Z, when the coupon expires. */
		const END = 1798761600;

		/** Applied by the sale page's checkout links. */
		const COUPON = 'EMCPWINTER';

		const URL = 'https://emcptools.com/winter-sale/';

		/** Off the plugin and Cloud. */
		const PERCENT = 40;

		/**
		 * Whether the sale is running.
		 *
		 * @param int|null $now Unix time; defaults to now.
		 */
		public static function active( ?int $now = null ): bool {
			$now = null === $now ? time() : $now;
			return $now >= self::START && $now < self::END;
		}
	}
}
