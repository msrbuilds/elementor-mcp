<?php
/**
 * Links in Elementor data that hold a post ID instead of an address (ticket 218).
 *
 * A number in a setting is only a link when the widget says so, so this reads three
 * known kinds and nothing else:
 *  - Elementor Pro's Internal URL tag (`internal-url`, content and media),
 *  - the link of an atomic (v4) element that points at a post,
 *  - the "Existing Page" links of Premium Addons widgets.
 * A setting counts only while its control is in use: Elementor keeps the ID of a link
 * that was switched back to a plain address.
 *
 * @package EMCP_Tools
 * @since   3.24.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds post IDs used as links on an Elementor page.
 */
class EMCP_Tools_Elementor_Id_Links {

	/** Premium Addons' control for picking a post. */
	const PREMIUM_CONTROL = 'premium-post-filter';

	/**
	 * The ID links of one page. Reads the row itself: the meta cache would keep the
	 * data of every scanned page in memory.
	 *
	 * @param int $post_id Post ID.
	 * @return array<int,array{target:int,element_id:string,widget:string,setting:string}>
	 */
	public static function of_post( int $post_id ): array {
		global $wpdb;
		if ( ! class_exists( '\Elementor\Plugin' ) || ! isset( \Elementor\Plugin::$instance->elements_manager ) ) {
			return array(); // Without Elementor the page shows its plain content, which is scanned anyway.
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- see above; the LIKEs skip pages without such a link.
		$json = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT d.meta_value FROM {$wpdb->postmeta} d INNER JOIN {$wpdb->postmeta} m ON m.post_id = d.post_id AND m.meta_key = '_elementor_edit_mode' AND m.meta_value = 'builder' WHERE d.post_id = %d AND d.meta_key = '_elementor_data' AND ( d.meta_value LIKE %s OR d.meta_value LIKE %s OR d.meta_value LIKE %s ) ORDER BY d.meta_id ASC LIMIT 1",
				$post_id,
				'%internal-url%',
				'%existing%',
				'%"query"%'
			)
		);
		$tree = is_string( $json ) ? json_decode( $json, true ) : null;
		return is_array( $tree ) ? self::in_tree( $tree ) : array();
	}

	/**
	 * @param array $elements Elementor element tree.
	 * @return array<int,array{target:int,element_id:string,widget:string,setting:string}>
	 */
	public static function in_tree( array $elements ): array {
		$out = array();
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			$settings = is_array( $element['settings'] ?? null ) ? $element['settings'] : array();
			$found    = self::atomic( $settings );
			$text     = (string) wp_json_encode( $settings );
			if ( false !== strpos( $text, '__dynamic__' ) || false !== strpos( $text, 'existing' ) ) {
				$found = array_merge( $found, self::classic( $element ) );
			}
			foreach ( $found as list( $setting, $target ) ) {
				$out[] = array(
					'target'     => $target,
					'element_id' => (string) ( $element['id'] ?? '' ),
					'widget'     => (string) ( $element['widgetType'] ?? $element['elType'] ?? '' ),
					'setting'    => $setting,
				);
			}
			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$out = array_merge( $out, self::in_tree( $element['elements'] ) );
			}
		}
		return $out;
	}

	/**
	 * Links of atomic elements.
	 *
	 * @param array  $settings Settings, or a value inside them.
	 * @param string $path     Setting name.
	 * @return array<int,array{0:string,1:int}>
	 */
	private static function atomic( array $settings, string $path = '' ): array {
		$out = array();
		foreach ( $settings as $key => $value ) {
			if ( ! is_array( $value ) || '__dynamic__' === $key || ! empty( $value['disabled'] ) ) {
				continue;
			}
			$here = '' === $path ? (string) $key : $path . '.' . $key;
			if ( 'link' !== ( $value['$$type'] ?? '' ) ) {
				$out = array_merge( $out, self::atomic( $value, $here ) );
				continue;
			}
			$to   = $value['value']['destination'] ?? null;
			$kind = is_array( $to ) ? ( $to['$$type'] ?? '' ) : '';
			if ( 'query' === $kind ) {
				$target = self::id( $to['value'] ?? null );
			} elseif ( 'dynamic' === $kind && 'internal-url' === ( $to['value']['name'] ?? '' ) ) {
				$tag    = (array) ( $to['value']['settings'] ?? array() );
				$type   = is_array( $tag['type'] ?? null ) ? ( $tag['type']['value'] ?? '' ) : ( $tag['type'] ?? '' );
				$target = 'post' === $type ? self::id( $tag['post_id'] ?? null ) : ( 'attachment' === $type ? self::id( $tag['attachment_id'] ?? null ) : 0 );
			} else {
				$target = 0;
			}
			if ( $target > 0 ) {
				$out[] = array( $here, $target );
			}
		}
		return $out;
	}

	/** An ID in any of the wrappings atomic values come in. */
	private static function id( $value ): int {
		for ( $i = 0; $i < 5 && is_array( $value ); $i++ ) {
			$value = $value['id'] ?? $value['value'] ?? null;
		}
		return is_numeric( $value ) ? (int) $value : 0;
	}

	/**
	 * Internal URL tags and Premium Addons links, judged by the widget's own controls.
	 *
	 * @param array $element Element data.
	 * @return array<int,array{0:string,1:int}>
	 */
	private static function classic( array $element ): array {
		try {
			$widget = \Elementor\Plugin::$instance->elements_manager->create_element_instance( array_merge( $element, array( 'elements' => array() ) ) );
			if ( ! $widget ) {
				return array(); // Its plugin is off: Elementor shows nothing here.
			}
			// With the defaults filled in, repeater rows included.
			return self::by_controls( $widget, (array) $widget->get_controls(), (array) $widget->get_settings(), (string) ( $element['widgetType'] ?? '' ) );
		} catch ( \Throwable $e ) {
			return array(); // Another plugin's widget failed: no link is better than a wrong one.
		}
	}

	/**
	 * @param object $widget   Elementor element.
	 * @param array  $controls Controls of this level.
	 * @param array  $settings Settings of this level.
	 * @param string $type     Widget type.
	 * @param string $path     Prefix for the setting name.
	 * @return array<int,array{0:string,1:int}>
	 */
	private static function by_controls( $widget, array $controls, array $settings, string $type, string $path = '' ): array {
		$out     = array();
		$dynamic = is_array( $settings['__dynamic__'] ?? null ) ? $settings['__dynamic__'] : array();
		foreach ( $controls as $key => $control ) {
			$name  = (string) ( $control['name'] ?? $key );
			$value = $settings[ $name ] ?? null;
			$rows  = ! empty( $control['fields'] ) && is_array( $control['fields'] ) && is_array( $value );
			$pick  = self::PREMIUM_CONTROL === ( $control['type'] ?? '' ) && empty( $control['multiple'] ) && false !== strpos( $name, 'existing' ) && 0 === strpos( $type, 'premium-' );
			$tag   = isset( $dynamic[ $name ] ) && is_string( $dynamic[ $name ] ) ? self::tag_target( $dynamic[ $name ] ) : 0;
			if ( ( ! $rows && ! $pick && ! $tag ) || ! $widget->is_control_visible( $control, $settings, $controls ) ) {
				continue;
			}
			if ( $rows ) {
				$fields = array_column( $control['fields'], null, 'name' );
				foreach ( $value as $i => $row ) {
					$out = is_array( $row ) ? array_merge( $out, self::by_controls( $widget, $fields, $row, $type, $path . $name . '[' . $i . '].' ) ) : $out;
				}
				continue;
			}
			$target = $tag ? $tag : ( is_numeric( $value ) ? (int) $value : 0 );
			if ( $target > 0 ) {
				$out[] = array( $path . $name, $target );
			}
		}
		return $out;
	}

	/** Post or media ID of an Internal URL tag, 0 for any other tag. */
	private static function tag_target( string $text ): int {
		if ( false === strpos( $text, 'name="internal-url"' ) || ! preg_match( '/settings="([^"]*)"/', $text, $m ) ) {
			return 0;
		}
		$tag  = json_decode( urldecode( $m[1] ), true );
		$keys = array( 'post' => 'post_id', 'attachment' => 'attachment_id' );
		$key  = is_array( $tag ) ? ( $keys[ $tag['type'] ?? '' ] ?? '' ) : '';
		return '' !== $key && is_numeric( $tag[ $key ] ?? null ) ? (int) $tag[ $key ] : 0;
	}
}
