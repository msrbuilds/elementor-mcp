<?php
/**
 * Value rules for the option editor (get-option, patch-option; GitHub #233).
 *
 * Pure functions, no database: which option names are accepted, which options are never
 * read or written, how a stored value is decoded (and when it is refused), and how a list of
 * path changes applies to a decoded array.
 *
 * @package EMCP_Tools
 * @since   3.23.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** @since 3.23.4 */
final class EMCP_Tools_Option_Value {

	/** Largest stored or resulting serialized value, in bytes. */
	const MAX_BYTES = 1048576;

	/** Deepest array nesting; the root array is level 1. */
	const MAX_DEPTH = 32;

	/** Longest path, in segments. */
	const MAX_PATH = 16;

	/** Most changes in one call. */
	const MAX_CHANGES = 50;

	/** Longest option name (the option_name column). */
	const MAX_NAME = 191;

	/** Names update_option() redirects to another option (wp-includes/option.php). */
	const DEPRECATED = array( 'blacklist_keys', 'comment_whitelist' );

	/** Salts and keys: never read, never written. */
	const SECRETS = array( 'auth_key', 'auth_salt', 'secure_auth_key', 'secure_auth_salt', 'logged_in_key', 'logged_in_salt', 'nonce_key', 'nonce_salt', 'recovery_keys' );

	/** Core options never written; the roles option name is passed in because it carries the table prefix. */
	const WRITE_DENY = array( 'active_plugins', 'siteurl', 'home', 'template', 'stylesheet', 'cron', 'default_role', 'users_can_register', 'admin_email', 'new_admin_email', 'uninstall_plugins', 'upload_path', 'upload_url_path', 'wp_force_deactivated_plugins', 'rewrite_rules' );

	/** Name prefixes never written. */
	const WRITE_DENY_PREFIXES = array( '_transient_', '_site_transient_', 'emcp_', 'elementor_mcp_', 'fs_' );

	/** Name prefixes never read. */
	const READ_DENY_PREFIXES = array( 'emcp_', 'elementor_mcp_', 'fs_' );

	/** Why a requested option name is refused before any lookup, or null. */
	public static function name_refusal( string $name ): ?WP_Error {
		if ( '' === $name || trim( $name ) !== $name || strlen( $name ) > self::MAX_NAME || in_array( strtolower( $name ), self::DEPRECATED, true ) ) {
			return new WP_Error( 'invalid_option_name', __( 'Give the option name exactly as it is stored: no leading or trailing spaces, at most 191 characters, and not a name WordPress redirects to another option.', 'emcp-tools' ), array( 'status' => 400 ) );
		}
		return null;
	}

	/** Whether patch-option refuses to write this stored option. */
	public static function write_denied( string $stored_name, string $roles_option ): bool {
		$n = strtolower( $stored_name );
		if ( in_array( $n, self::SECRETS, true ) || in_array( $n, self::WRITE_DENY, true ) || strtolower( $roles_option ) === $n ) {
			return true;
		}
		return self::has_prefix( $n, self::WRITE_DENY_PREFIXES );
	}

	/** Whether get-option refuses to read this stored option (secrets). */
	public static function read_denied( string $stored_name ): bool {
		$n = strtolower( $stored_name );
		return in_array( $n, self::SECRETS, true ) || self::has_prefix( $n, self::READ_DENY_PREFIXES );
	}

	/**
	 * Decode a stored option value, or say why it cannot be edited.
	 *
	 * @return array{value: array}|WP_Error option_too_large, malformed_value, holds_objects,
	 *         holds_references, too_deep, not_round_trip, not_json_safe, not_an_array.
	 */
	public static function decode( string $raw ) {
		if ( strlen( $raw ) > self::MAX_BYTES ) {
			return self::error( 'option_too_large', __( 'The option is larger than 1 MB.', 'emcp-tools' ) );
		}
		if ( ! is_serialized( $raw ) ) {
			return self::error( 'not_an_array', __( 'The option is not a PHP-serialized array.', 'emcp-tools' ) );
		}
		$value = @unserialize(
			$raw,
			array(
				'allowed_classes' => false,
				'max_depth'       => self::MAX_DEPTH * 2,
			)
		); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
		if ( false === $value && 'b:0;' !== $raw ) {
			return self::error( 'malformed_value', __( 'The stored value is not valid serialized data.', 'emcp-tools' ) );
		}
		$walk = self::walk( $value, 1 );
		if ( is_wp_error( $walk ) ) {
			return $walk;
		}
		if ( serialize( $value ) !== $raw ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
			return self::error( 'not_round_trip', __( 'Writing this value back would change parts of it nobody edited, so it is not edited here.', 'emcp-tools' ) );
		}
		if ( ! self::json_safe( $value ) ) {
			return self::json_error();
		}
		if ( ! is_array( $value ) ) {
			return self::error( 'not_an_array', __( 'The option is not a PHP-serialized array.', 'emcp-tools' ) );
		}
		return array( 'value' => $value );
	}

	/**
	 * Apply path changes to a decoded array, in order.
	 *
	 * @param array $value   Decoded option value.
	 * @param array $changes list<array{op: string, path: array, value?: mixed}>.
	 * @return array{value: array, changes: array}|WP_Error
	 */
	public static function apply( array $value, array $changes ) {
		if ( ! array_is_list( $changes ) || count( $changes ) < 1 || count( $changes ) > self::MAX_CHANGES ) {
			return self::error( 'invalid_changes', __( 'Send between 1 and 50 changes.', 'emcp-tools' ) );
		}
		$report = array();
		foreach ( $changes as $i => $change ) {
			$op = is_array( $change ) ? (string) ( $change['op'] ?? '' ) : '';
			if ( ! in_array( $op, array( 'set', 'delete', 'append' ), true ) || ( 'delete' !== $op && ! array_key_exists( 'value', $change ) ) ) {
				/* translators: %d: change number, from 1. */
				return self::error( 'invalid_changes', sprintf( __( 'Change %d needs op set, delete or append, and a value unless it deletes.', 'emcp-tools' ), $i + 1 ) );
			}
			$path = self::path( $change['path'] ?? null );
			if ( is_wp_error( $path ) ) {
				return $path;
			}
			$r = self::apply_one( $value, $op, $path, $change['value'] ?? null );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			$value    = $r['value'];
			$report[] = array(
				'path'        => $path,
				'op'          => $op,
				'before'      => $r['before'],
				'after'       => $r['after'],
				'before_type' => $r['existed'] ? self::type_of( $r['before'] ) : null,
				'after_type'  => 'delete' === $op ? null : self::type_of( $r['after'] ),
				'warnings'    => ( 'set' === $op && $r['existed'] && self::type_of( $r['before'] ) !== self::type_of( $r['after'] ) ) ? array( 'type_changed' ) : array(),
			);
		}
		if ( strlen( serialize( $value ) ) > self::MAX_BYTES ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
			return self::error( 'result_too_large', __( 'The changed option would be larger than 1 MB.', 'emcp-tools' ) );
		}
		$walk = self::walk( $value, 1 );
		if ( is_wp_error( $walk ) ) {
			return $walk;
		}
		if ( ! self::json_safe( $value ) ) {
			return self::json_error();
		}
		return array(
			'value'   => $value,
			'changes' => $report,
		);
	}

	/** array, string, integer, float, boolean or null. */
	public static function type_of( $v ): string {
		if ( is_array( $v ) ) {
			return 'array';
		}
		if ( is_string( $v ) ) {
			return 'string';
		}
		if ( is_int( $v ) ) {
			return 'integer';
		}
		if ( is_float( $v ) ) {
			return 'float';
		}
		if ( is_bool( $v ) ) {
			return 'boolean';
		}
		return 'null';
	}

	/** The value at a path, and whether it exists. @return array{0: bool, 1: mixed} */
	public static function at( array $value, array $path ): array {
		$node = $value;
		foreach ( $path as $key ) {
			if ( ! is_array( $node ) || ! array_key_exists( $key, $node ) ) {
				return array( false, null );
			}
			$node = $node[ $key ];
		}
		return array( true, $node );
	}

	/** A validated path: 1 to MAX_PATH string or non-negative integer segments. @return array|WP_Error */
	private static function path( $raw ) {
		if ( ! is_array( $raw ) || ! array_is_list( $raw ) || count( $raw ) < 1 || count( $raw ) > self::MAX_PATH ) {
			return self::error( 'invalid_path', __( 'A path is a list of 1 to 16 keys from the top of the option, for example ["translateable_content", "paths"].', 'emcp-tools' ) );
		}
		foreach ( $raw as $segment ) {
			if ( ! ( is_string( $segment ) || ( is_int( $segment ) && $segment >= 0 ) ) ) {
				return self::error( 'invalid_path', __( 'Path keys are strings or list positions of 0 or more.', 'emcp-tools' ) );
			}
		}
		return $raw;
	}

	/** @return array{value: array, before: mixed, after: mixed, existed: bool}|WP_Error */
	private static function apply_one( array $value, string $op, array $path, $new ) {
		$last   = array_pop( $path );
		$parent = $value;
		foreach ( $path as $key ) {
			if ( ! is_array( $parent ) || ! array_key_exists( $key, $parent ) || ! is_array( $parent[ $key ] ) ) {
				return self::missing();
			}
			$parent = $parent[ $key ];
		}
		$is_list = array() !== $parent && array_is_list( $parent );
		$existed = array_key_exists( $last, $parent );
		$before  = $existed ? $parent[ $last ] : null;

		if ( 'append' === $op ) {
			if ( ! $existed ) {
				return self::missing();
			}
			if ( ! is_array( $before ) || ( array() !== $before && ! array_is_list( $before ) ) ) {
				return self::error( 'not_a_list', __( 'append needs a list (keys 0, 1, 2 ...) or an empty array at that path.', 'emcp-tools' ) );
			}
			$after           = $before;
			$after[]         = $new;
			$parent[ $last ] = $after;
		} elseif ( 'delete' === $op ) {
			if ( ! $existed ) {
				return self::missing();
			}
			$after = null;
			if ( $is_list ) {
				array_splice( $parent, (int) $last, 1 );
			} else {
				unset( $parent[ $last ] );
			}
		} else {
			if ( $is_list ) {
				if ( ! is_int( $last ) && ! ( is_string( $last ) && (string) (int) $last === $last ) ) {
					return self::error( 'not_a_map', __( 'This array is a list: address its items by position, not by name.', 'emcp-tools' ) );
				}
				if ( (int) $last < 0 || (int) $last > count( $parent ) ) {
					return self::error( 'index_out_of_range', __( 'A list position can be at most the list length (which adds at the end).', 'emcp-tools' ) );
				}
			}
			$after           = $new;
			$parent[ $last ] = $new;
		}
		return array(
			'value'   => self::put( $value, $path, $parent ),
			'before'  => $before,
			'after'   => $after,
			'existed' => $existed,
		);
	}

	/** $value with the array at $path replaced by $node. */
	private static function put( array $value, array $path, array $node ): array {
		if ( array() === $path ) {
			return $node;
		}
		$key           = array_shift( $path );
		$value[ $key ] = self::put( $value[ $key ], $path, $node );
		return $value;
	}

	/** Objects, references and depth, in one pass. @return true|WP_Error */
	private static function walk( $value, int $depth ) {
		if ( is_object( $value ) ) {
			return self::error( 'holds_objects', __( 'The option holds PHP objects, which are never decoded or written here.', 'emcp-tools' ) );
		}
		if ( ! is_array( $value ) ) {
			return true;
		}
		if ( $depth > self::MAX_DEPTH ) {
			return self::error( 'too_deep', __( 'The option is nested deeper than 32 levels.', 'emcp-tools' ) );
		}
		foreach ( array_keys( $value ) as $key ) {
			if ( null !== ReflectionReference::fromArrayElement( $value, $key ) ) {
				return self::error( 'holds_references', __( 'The option holds PHP references, which cannot be edited faithfully.', 'emcp-tools' ) );
			}
			$r = self::walk( $value[ $key ], $depth + 1 );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
		}
		return true;
	}

	/** Whether a JSON round trip gives back the same PHP value. */
	private static function json_safe( $value ): bool {
		try {
			$json = json_encode( $value, JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			return json_decode( $json, true, 512, JSON_THROW_ON_ERROR ) === $value;
		} catch ( \JsonException $e ) {
			return false;
		}
	}

	private static function has_prefix( string $name, array $prefixes ): bool {
		foreach ( $prefixes as $prefix ) {
			if ( 0 === strpos( $name, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	private static function missing(): WP_Error {
		return self::error( 'path_not_found', __( 'Nothing exists at that path. Only the last key of a path may be new.', 'emcp-tools' ) );
	}

	private static function json_error(): WP_Error {
		return self::error( 'not_json_safe', __( 'The value holds text that is not valid UTF-8, or a number JSON cannot hold, so it cannot be shown or edited faithfully.', 'emcp-tools' ) );
	}

	private static function error( string $code, string $message ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => 400 ) );
	}
}
