<?php
/**
 * Triggers and timing rules of an Elementor Pro popup.
 *
 * Elementor Pro keeps both in one meta, `_elementor_popup_display_settings`, as
 * { triggers: {...}, timing: {...} } with flat keys: a group switch such as
 * `page_load` = 'yes' and its fields such as `page_load_delay` = 3. Until 3.24.2 EMCP
 * wrote two metas nothing reads, so popups set up over MCP never opened.
 *
 * What can be set comes from Elementor Pro's own controls, so a rule a later version
 * adds works without a change here.
 *
 * @package EMCP_Tools
 * @since   3.24.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns tool input into Elementor Pro's popup display settings.
 */
class EMCP_Tools_Elementor_Popup_Settings {

	const META = '_elementor_popup_display_settings';

	/** Names the tool has always documented => Elementor's group. */
	const TRIGGERS = array(
		'on_page_load'   => 'page_load',
		'on_scroll'      => 'scrolling',
		'on_scroll_to'   => 'scrolling_to',
		'on_click'       => 'click',
		'on_inactivity'  => 'inactivity',
		'on_exit_intent' => 'exit_intent',
	);

	/** One-value timing rules => group and field. */
	const TIMING = array(
		'devices'                 => array( 'devices', 'devices' ),
		'show_after_x_page_views' => array( 'page_views', 'views' ),
		'show_after_x_sessions'   => array( 'sessions', 'sessions' ),
		'show_up_to_x_times'      => array( 'times', 'times' ),
		'url_contains'            => array( 'url', 'url', 'show' ),
		'url_not_contains'        => array( 'url', 'url', 'hide' ),
	);

	/**
	 * The stored settings with a change applied. Rules the change does not name stay.
	 *
	 * @param array      $stored   Current { triggers, timing }.
	 * @param array|null $triggers Trigger input, or null.
	 * @param array|null $timing   Timing input, or null.
	 * @param array      $controls { triggers: controls, timing: controls } from Elementor Pro.
	 * @return array|WP_Error { triggers, timing }.
	 */
	public static function merge( array $stored, ?array $triggers, ?array $timing, array $controls ) {
		$out = array(
			'triggers' => is_array( $stored['triggers'] ?? null ) ? $stored['triggers'] : array(),
			'timing'   => is_array( $stored['timing'] ?? null ) ? $stored['timing'] : array(),
		);
		foreach ( array( 'triggers' => $triggers, 'timing' => $timing ) as $part => $input ) {
			if ( null === $input ) {
				continue;
			}
			$change = 'timing' === $part ? self::simple_timing( $input ) : self::named_triggers( $input );
			if ( ! is_wp_error( $change ) ) {
				$change = self::flat( $change, $controls[ $part ] ?? array(), $part );
			}
			if ( is_wp_error( $change ) ) {
				return $change;
			}
			$out[ $part ] = array_merge( $out[ $part ], $change );
		}
		return $out;
	}

	/**
	 * Names of the groups that are on.
	 *
	 * @param array $settings One part of the stored settings.
	 * @param array $controls Its controls.
	 * @return string[]
	 */
	public static function active( array $settings, array $controls ): array {
		return array_values( array_filter( self::groups( $controls ), static function ( $group ) use ( $settings ) {
			return ! empty( $settings[ $group ] );
		} ) );
	}

	/**
	 * Read a popup's controls with their choices. Over WP-CLI Elementor builds controls
	 * as for a page view and drops the choices, and a wrong one (a device "watch") would
	 * be stored and keep the popup shut without a word. So the two stacks are built once
	 * more in editor mode, and Elementor gets its own back.
	 *
	 * @param callable $read Opens the popup and reads its controls.
	 * @return mixed What $read returns.
	 */
	public static function with_options( callable $read ) {
		$performance = 'Elementor\\Core\\Frontend\\Performance';
		$class       = 'Elementor\\Controls_Manager';
		$manager     = class_exists( '\\Elementor\\Plugin' ) ? ( \Elementor\Plugin::$instance->controls_manager ?? null ) : null;
		if ( ! $manager instanceof $class || ! property_exists( $class, 'stacks' ) || ! class_exists( $performance )
			|| ! property_exists( $performance, 'is_frontend' ) || ! $performance::should_optimize_controls() ) {
			return $read();
		}
		$mode   = Closure::bind(
			static function ( bool $value ): void {
				self::$is_frontend = $value;
			},
			null,
			$performance
		);
		$stacks = Closure::bind(
			static function ( $m, ?array $put = null ): array {
				$old = array();
				foreach ( array( 'popup_triggers', 'popup_timing' ) as $name ) {
					if ( isset( $m->stacks[ $name ] ) ) {
						$old[ $name ] = $m->stacks[ $name ];
					}
					unset( $m->stacks[ $name ] );
				}
				$m->stacks = array_merge( $m->stacks, $put ?? array() );
				return $old;
			},
			null,
			$class
		);
		$old    = $stacks( $manager );
		$mode( false );
		try {
			return $read();
		} finally {
			$mode( true );
			$stacks( $manager, $old );
		}
	}

	/** Documented trigger names to Elementor's. */
	private static function named_triggers( array $input ) {
		$out = array();
		foreach ( $input as $name => $value ) {
			$group = self::TRIGGERS[ $name ] ?? (string) $name;
			if ( isset( $out[ $group ] ) ) {
				return self::invalid( (string) $name, __( 'This rule was sent twice, under two names.', 'emcp-tools' ) );
			}
			$out[ $group ] = $value;
		}
		return $out;
	}

	/** One-value timing rules to groups. Zero, an empty text and an empty list switch a rule off. */
	private static function simple_timing( array $input ) {
		$out = array();
		$off = array();
		foreach ( $input as $name => $value ) {
			$rule = self::TIMING[ $name ] ?? null;
			if ( null === $rule || ( 'devices' === $name && is_array( $value ) && array_values( $value ) !== $value ) ) {
				if ( isset( $out[ $name ] ) ) {
					return self::invalid( (string) $name, __( 'This rule was sent twice, under two names.', 'emcp-tools' ) );
				}
				$out[ $name ] = $value;
				continue;
			}
			if ( empty( $value ) ) {
				$off[ $rule[0] ] = array( 'enabled' => false );
				continue;
			}
			if ( isset( $out[ $rule[0] ] ) ) {
				return self::invalid( (string) $name, __( 'Elementor holds one rule of this kind per popup. Send only one.', 'emcp-tools' ) );
			}
			$out[ $rule[0] ] = array( $rule[1] => $value ) + ( isset( $rule[2] ) ? array( 'action' => $rule[2] ) : array() );
		}
		return $out + $off;
	}

	/**
	 * Groups to Elementor's flat keys, every value checked against its control.
	 *
	 * @param array  $input    Group => true, false or its fields; Elementor's own flat keys work too.
	 * @param array  $controls Controls.
	 * @param string $part     triggers or timing.
	 * @return array|WP_Error
	 */
	private static function flat( array $input, array $controls, string $part ) {
		$groups = self::groups( $controls );
		$out    = array();
		foreach ( $input as $name => $value ) {
			$name = (string) $name;
			if ( ! in_array( $name, $groups, true ) ) {
				$value = self::field( $name, $value, $controls );
				if ( is_wp_error( $value ) ) {
					return 'unknown' !== $value->get_error_code() ? $value : self::invalid(
						$name,
						/* translators: 1: triggers or timing, 2: list of names. */
						sprintf( __( 'Unknown name in %1$s. Known: %2$s.', 'emcp-tools' ), $part, implode( ', ', array_merge( 'triggers' === $part ? array_keys( self::TRIGGERS ) : array_keys( self::TIMING ), $groups ) ) )
					);
				}
				$out[ $name ] = $value;
				continue;
			}
			if ( is_scalar( $value ) && in_array( $value, array( true, false, 1, 0, 'yes', 'no', '' ), true ) ) {
				$value = array( 'enabled' => in_array( $value, array( true, 1, 'yes' ), true ) );
			}
			if ( ! is_array( $value ) ) {
				return self::invalid( $name, __( 'Send true, false or an object with its fields.', 'emcp-tools' ) );
			}
			$out[ $name ] = false === filter_var( $value['enabled'] ?? true, FILTER_VALIDATE_BOOLEAN ) ? '' : 'yes';
			unset( $value['enabled'] );
			foreach ( $value as $field => $field_value ) {
				$key   = $name . '_' . $field;
				$clean = self::field( $key, $field_value, $controls );
				if ( is_wp_error( $clean ) ) {
					return 'unknown' !== $clean->get_error_code() ? $clean : self::invalid(
						$name . '.' . $field,
						/* translators: %s: list of names. */
						sprintf( __( 'Unknown field. Known: %s.', 'emcp-tools' ), implode( ', ', array_merge( array( 'enabled' ), self::fields( $name, $controls ) ) ) )
					);
				}
				$out[ $key ] = $clean;
			}
		}
		return $out;
	}

	/** Group switches among the controls. */
	private static function groups( array $controls ): array {
		return array_keys( array_filter( $controls, static function ( $control ) {
			return 'switcher' === ( $control['type'] ?? '' );
		} ) );
	}

	/** Field names of a group, without its prefix. */
	private static function fields( string $group, array $controls ): array {
		$out = array();
		foreach ( $controls as $key => $control ) {
			if ( isset( $control['condition'][ $group ] ) && 'hidden' !== $control['type'] ) {
				$out[] = substr( (string) $key, strlen( $group ) + 1 );
			}
		}
		return $out;
	}

	/**
	 * One value in the type Elementor's front end compares with (a click count is
	 * compared with ===, so "2" would never match).
	 *
	 * @param string $key      Flat key.
	 * @param mixed  $value    Value.
	 * @param array  $controls Controls.
	 * @return mixed|WP_Error Code `unknown` for a key without a field.
	 */
	private static function field( string $key, $value, array $controls ) {
		$control = $controls[ $key ] ?? null;
		$type    = $control['type'] ?? '';
		if ( ! in_array( $type, array( 'number', 'select', 'select2', 'text', 'date_time' ), true ) ) {
			return new WP_Error( 'unknown', $key );
		}
		// See with_options() for WP-CLI, where Elementor leaves them out.
		$options = array_map( 'strval', array_keys( (array) ( $control['options'] ?? array() ) ) );

		if ( 'number' === $type ) {
			if ( ! is_numeric( $value ) || ( isset( $control['min'] ) && $value < $control['min'] ) || ( ! empty( $control['max'] ) && $value > $control['max'] ) ) {
				/* translators: 1: lowest value, 2: highest value or "any". */
				return self::invalid( $key, sprintf( __( 'Send a number from %1$s to %2$s.', 'emcp-tools' ), $control['min'] ?? 0, ! empty( $control['max'] ) ? $control['max'] : __( 'any', 'emcp-tools' ) ) );
			}
			return $value + 0;
		}
		if ( 'select2' === $type && ! empty( $control['multiple'] ) ) {
			$list = is_array( $value ) ? array_values( $value ) : array( $value );
			if ( array_filter( $list, 'is_scalar' ) !== $list || ( $options && array_diff( array_map( 'strval', $list ), $options ) ) ) {
				/* translators: %s: list of values. */
				return self::invalid( $key, sprintf( __( 'Send a list of these: %s.', 'emcp-tools' ), implode( ', ', $options ) ) );
			}
			return array_map( 'sanitize_text_field', array_map( 'strval', $list ) );
		}
		if ( ! is_scalar( $value ) ) {
			return self::invalid( $key, __( 'Send a text.', 'emcp-tools' ) );
		}
		$value = trim( sanitize_text_field( (string) $value ) );
		if ( $options && ! in_array( $value, $options, true ) ) {
			/* translators: %s: list of values. */
			return self::invalid( $key, sprintf( __( 'Send one of these: %s.', 'emcp-tools' ), implode( ', ', array_filter( $options, 'strlen' ) ) ) );
		}
		if ( 'date_time' === $type && '' !== $value && ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value ) ) {
			return self::invalid( $key, __( 'Send a date as YYYY-MM-DD HH:MM.', 'emcp-tools' ) );
		}
		return $value;
	}

	private static function invalid( string $name, string $why ): WP_Error {
		return new WP_Error( 'invalid_popup_setting', $name . ': ' . $why, array( 'status' => 400 ) );
	}
}
