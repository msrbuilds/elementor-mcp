<?php
/**
 * JSON Schema compatibility layer for the tool input/output schemas.
 *
 * Different MCP clients accept different JSON Schema dialects, so every ability
 * schema is normalized here before it reaches the Abilities API:
 *   - sanitize(): strips empty enum values and keeps empty `properties` as `{}`
 *     (Gemini / Antigravity reject those).
 *   - strictify(): optional, opt-in OpenAI strict function-calling form — every
 *     property required, optionals nullable, additionalProperties:false (CrewAI
 *     and other OpenAI-compatible stacks require it; it would break Gemini, so
 *     it's gated behind the `emcp_tools_strict_schemas` option/filter).
 *
 * `register_ability()` is the single entry point all ability classes use to
 * register a tool; the global `emcp_tools_register_ability()` shim (defined at
 * the bottom of this file) forwards to it so call sites stay terse.
 *
 * @package EMCP_Tools
 * @since   2.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-post-read-access.php';

/**
 * Schema normalization + ability registration.
 *
 * @since 2.1.0
 */
class EMCP_Tools_Schema_Compat {

	const STRICT_OPTION = 'emcp_tools_strict_schemas';

	/** Compact-mode tools whose `arguments` belong to another tool, checked by that tool's own wrapper. */
	const META_TOOLS = array( 'emcp-tools/call-tool', 'emcp-tools/get-tool-schema', 'emcp-tools/list-tools' );

	/**
	 * Registers an ability with normalized (and optionally strict) schemas.
	 *
	 * @since 2.1.0 (extracted from emcp_tools_register_ability, since 1.4.3)
	 *
	 * @param string $name The ability name.
	 * @param array  $args The ability arguments.
	 * @return mixed The result of wp_register_ability().
	 */
	public static function register_ability( string $name, array $args ) {
		$builder = class_exists( 'EMCP_Tools_Page_Builders' ) ? EMCP_Tools_Page_Builders::$registering : '';
		if ( '' !== $builder && isset( $args['execute_callback'] ) && is_callable( $args['execute_callback'] ) ) {
			$callback = $args['execute_callback'];
			$args['execute_callback'] = static function ( ...$input ) use ( $builder, $callback ) {
				if ( ! EMCP_Tools_Page_Builders::enabled( $builder ) ) {
					return new WP_Error( 'builder_disabled', __( 'This page builder integration is disabled.', 'emcp-tools' ) );
				}
				return $callback( ...$input );
			};
		}
		$args   = self::add_open_editor_override( $args );
		$strict = self::use_strict_schemas();

		if ( isset( $args['input_schema'] ) && is_array( $args['input_schema'] ) ) {
			$args['input_schema'] = self::sanitize( $args['input_schema'] );
			if ( $strict ) {
				$args['input_schema'] = self::strictify( $args['input_schema'] );
			}
		}
		if ( isset( $args['output_schema'] ) && is_array( $args['output_schema'] ) ) {
			$args['output_schema'] = self::sanitize( $args['output_schema'] );
		}

		if ( isset( $args['execute_callback'] ) && is_callable( $args['execute_callback'] ) ) {
			$readonly = ! empty( $args['meta']['annotations']['readonly'] );
			$output   = ( isset( $args['output_schema'] ) && is_array( $args['output_schema'] ) ) ? $args['output_schema'] : null;
			$args['execute_callback'] = self::wrap_execute_callback( $args['execute_callback'], $name, $readonly, $output );
		}

		return wp_register_ability( $name, $args );
	}

	/**
	 * Gives an Elementor write tool the `ignore_open_editor` argument (#168).
	 *
	 * Applies while the registrar registers the Elementor tools (Page_Builders::$registering
	 * is 'elementor'), to tools that are
	 * not read-only and take a `post_id`. A call passing `ignore_open_editor: true`
	 * runs with EMCP_Tools_Elementor_Editor_Sync's open-editor check switched off.
	 *
	 * @since 3.21.0
	 *
	 * @param array $args Ability arguments.
	 * @return array
	 */
	private static function add_open_editor_override( array $args ): array {
		if ( ! class_exists( 'EMCP_Tools_Elementor_Editor_Sync' ) || ! class_exists( 'EMCP_Tools_Page_Builders' ) || 'elementor' !== EMCP_Tools_Page_Builders::$registering ) {
			return $args;
		}
		if ( ! empty( $args['meta']['annotations']['readonly'] ) || ! isset( $args['input_schema']['properties']['post_id'] ) || ! isset( $args['execute_callback'] ) || ! is_callable( $args['execute_callback'] ) ) {
			return $args;
		}
		$arg = EMCP_Tools_Elementor_Editor_Sync::OVERRIDE_ARG;
		$args['input_schema']['properties'][ $arg ] = array(
			'type'        => 'boolean',
			'description' => __( 'Write even though the page looks open in the Elementor editor with unsaved changes. Use only when the user confirms the editor was closed without saving; a later save from an open editor would discard this write.', 'emcp-tools' ),
		);
		$callback                 = $args['execute_callback'];
		$args['execute_callback'] = static function ( ...$call_args ) use ( $callback, $arg ) {
			$input = ( isset( $call_args[0] ) && is_array( $call_args[0] ) ) ? $call_args[0] : array();
			if ( empty( $input[ $arg ] ) ) {
				return $callback( ...$call_args );
			}
			return EMCP_Tools_Elementor_Editor_Sync::with_override(
				static function () use ( $callback, $call_args ) {
					return $callback( ...$call_args );
				}
			);
		};
		return $args;
	}

	/**
	 * Wraps a tool's execute callback so its return value is always a shape the
	 * MCP `structuredContent` field accepts.
	 *
	 * The MCP schema types `structuredContent` as `{ [key: string]: unknown }`,
	 * a JSON object. The adapter passes a tool's return value straight through
	 * to that field, so a tool returning a JSON *list* produces a response that
	 * strict clients reject with a dictionary-validation error.
	 *
	 * This bites any tool that forwards another API's payload verbatim. The
	 * WooCommerce dispatcher returns `WP_REST_Response::get_data()` as-is, and
	 * plenty of `wc/v3` routes answer with a top-level array (product lists,
	 * order lists, `reports/products/totals`, and so on).
	 *
	 * Fixing it here rather than in the vendored adapter means it survives
	 * `composer update`, and it covers every ability rather than the one route
	 * someone happened to hit. Reported against 3.6.0 with `woo-read`,
	 * `report-products-totals`.
	 *
	 * @since 3.6.1
	 *
	 * For non-read-only abilities the wrapper also runs the `emcp_tools_before_write`
	 * veto filter first: a listener (the Pro Memory Enforcer) can return a WP_Error
	 * to block the write — this is how approved `block`-severity project-memory
	 * guardrails are actually enforced. The default (no listener) allows the write.
	 *
	 * @param callable $callback The ability's execute callback.
	 * @param string   $name     Ability name (e.g. emcp-tools/delete-media).
	 * @param bool       $readonly      Whether the ability is read-only (no write veto).
	 * @param array|null $output_schema The ability's output schema, used to keep empty maps JSON objects (#184).
	 * @return callable
	 */
	/**
	 * Whether a tool is on the Tools screen's disabled list.
	 *
	 * @param string $name Ability name.
	 */
	public static function is_disabled( string $name ): bool {
		if ( ! function_exists( 'get_option' ) ) {
			return false;
		}
		$disabled = get_option( 'emcp_tools_disabled_tools', array() );
		return is_array( $disabled ) && in_array( $name, $disabled, true );
	}

	protected static function wrap_execute_callback( callable $callback, string $name = '', bool $readonly = false, ?array $output_schema = null ): callable {
		return static function () use ( $callback, $name, $readonly, $output_schema ) {
			$call_args = func_get_args();
			// A tool switched off on the Tools screen runs by no route: not the MCP server,
			// not call-tool, not the core Abilities REST endpoint (security report 2026-12-02).
			if ( '' !== $name && self::is_disabled( $name ) ) {
				return new WP_Error( 'tool_disabled', __( 'This tool is switched off. An administrator can turn it on under EMCP Tools, Tools.', 'emcp-tools' ), array( 'status' => 403 ) );
			}
			// A read tool given a post id reads only posts the user may read (security
			// report 2026-12-02, finding 2).
			// call-tool's inner tool runs through its own wrapper, which checks it.
			if ( isset( $call_args[0] ) && ! in_array( $name, self::META_TOOLS, true ) ) {
				$denied = $readonly
					? EMCP_Tools_Post_Read_Access::refusal( $call_args[0] )
					: EMCP_Tools_Post_Read_Access::write_refusal( $call_args[0] );
				if ( $denied ) {
					return $denied;
				}
			}
			if ( ! $readonly && function_exists( 'apply_filters' ) ) {
				$input = ( isset( $call_args[0] ) && is_array( $call_args[0] ) ) ? $call_args[0] : array();
				/**
				 * Veto a write before it runs. Return a WP_Error to block it (the
				 * Pro Memory Enforcer hooks this to honor approved `block`-severity
				 * project-memory guardrails). Default null = allow.
				 *
				 * @param null|WP_Error $veto  Null to allow; WP_Error to block.
				 * @param string        $name  Ability name.
				 * @param array         $input The ability input.
				 */
				$veto = apply_filters( 'emcp_tools_before_write', null, $name, $input );
				if ( is_wp_error( $veto ) ) {
					return $veto;
				}
			}
			++self::$depth;
			try {
				$result = self::normalize_result( $callback( ...$call_args ) );
				return null === $output_schema ? $result : self::coerce_empty_objects( $result, $output_schema );
			} finally {
				--self::$depth;
			}
		};
	}

	/**
	 * Turns empty PHP arrays into empty objects wherever the output schema declares a JSON object.
	 *
	 * PHP has one empty array for both `[]` and `{}`, and json_encode() writes it as `[]`. The
	 * adapter sends a tool result as `structuredContent`, and clients that check it against the
	 * declared output schema (Claude Code does) reject `"settings": []` with "data/settings must
	 * be object", while WordPress's own output check accepts it because rest_is_object() takes
	 * any array (#184: get-element-settings on a widget saved with no settings).
	 *
	 * Only an empty array at a position whose schema type is `object` (and not also `array`)
	 * changes; non-empty values are walked through `properties`, `additionalProperties` and
	 * `items` and otherwise left as they are. WP_Error and objects pass through untouched.
	 *
	 * @since 3.21.5
	 *
	 * @param mixed $value  The value (a tool result or part of it).
	 * @param array $schema The JSON Schema for that value.
	 * @return mixed
	 */
	public static function coerce_empty_objects( $value, array $schema ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		$types      = isset( $schema['type'] ) ? (array) $schema['type'] : array();
		$is_object  = in_array( 'object', $types, true );
		$is_array   = in_array( 'array', $types, true );
		$has_object = $is_object || ( empty( $types ) && ( isset( $schema['properties'] ) || isset( $schema['additionalProperties'] ) ) );

		if ( array() === $value ) {
			return ( $is_object && ! $is_array ) ? new stdClass() : $value;
		}

		if ( $has_object && ! array_is_list( $value ) ) {
			$properties = ( isset( $schema['properties'] ) && is_array( $schema['properties'] ) ) ? $schema['properties'] : array();
			$additional = ( isset( $schema['additionalProperties'] ) && is_array( $schema['additionalProperties'] ) ) ? $schema['additionalProperties'] : null;
			foreach ( $value as $key => $item ) {
				if ( isset( $properties[ $key ] ) && is_array( $properties[ $key ] ) ) {
					$value[ $key ] = self::coerce_empty_objects( $item, $properties[ $key ] );
				} elseif ( null !== $additional ) {
					$value[ $key ] = self::coerce_empty_objects( $item, $additional );
				}
			}
			return $value;
		}

		if ( ( $is_array || empty( $types ) ) && array_is_list( $value ) && isset( $schema['items'] ) && is_array( $schema['items'] ) && ! array_is_list( $schema['items'] ) ) {
			foreach ( $value as $index => $item ) {
				$value[ $index ] = self::coerce_empty_objects( $item, $schema['items'] );
			}
		}

		return $value;
	}

	/** @var int How many EMCP tool callbacks are running (nested calls count). */
	private static $depth = 0;

	/**
	 * Whether an EMCP tool callback is running. Kept here, released in a finally, because core's
	 * WP_Ability::execute() skips wp_after_execute_ability on an error result, a failed output
	 * check or an exception, so a before/after pair would stay raised in a long-lived process.
	 *
	 * @since 3.19.0
	 */
	public static function executing(): bool {
		return self::$depth > 0;
	}

	/**
	 * Over MCP a refused call reaches the agent as text only: the adapter keeps a WP_Error's
	 * message and drops its code and data. For EMCP's own tools, add the code and the small data
	 * an agent acts on (a version to retry with, a History id to undo) to the message. Only
	 * allowlisted keys with short values are shown.
	 *
	 * @since 3.24.0
	 *
	 * @param mixed  $result    The tool result.
	 * @param mixed  $args      The tool arguments (unused).
	 * @param string $tool_name The MCP tool name.
	 * @return mixed
	 */
	public static function describe_error( $result, $args = array(), $tool_name = '' ) {
		if ( ! is_wp_error( $result ) || 0 !== strpos( (string) $tool_name, 'emcp-tools' ) ) {
			return $result;
		}
		$code    = (string) $result->get_error_code();
		$message = (string) $result->get_error_message();
		if ( '' === $code || false !== strpos( $message, '(error code: ' ) ) {
			return $result;
		}
		$suffix  = ' (error code: ' . $code . ')';
		$details = self::error_details( $result->get_error_data() );
		if ( $details ) {
			$json = (string) wp_json_encode( $details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			if ( strlen( $json ) <= 600 ) {
				$suffix .= ' ' . $json;
			}
		}
		$out = new WP_Error( $code, $message . $suffix, $result->get_error_data() );
		foreach ( method_exists( $result, 'get_error_codes' ) ? $result->get_error_codes() : array() as $other ) {
			if ( $other !== $code ) {
				foreach ( $result->get_error_messages( $other ) as $m ) {
					$out->add( $other, $m );
				}
			}
		}
		return $out;
	}

	/**
	 * Error data keys an agent may see: versions, ids and the names of missing or unknown fields.
	 * An allowlist, so plugin error text, emails, captured output and row images stay out
	 * (security review 2026-12-01).
	 */
	private static function shown_error_key( string $key ): bool {
		return in_array( $key, array( 'version', 'current_version', 'expected_version', 'history_id', 'change_id', 'id', 'ids', 'missing', 'unknown', 'fields', 'field', 'tables', 'operation', 'retry_after', 'remaining', 'limit' ), true )
			|| (bool) preg_match( '/^[a-z][a-z0-9_]*_ids?$/', $key );
	}

	/** Error data safe and short enough to show an agent: scalars and short lists of scalars. */
	private static function error_details( $data ): array {
		if ( ! is_array( $data ) ) {
			return array();
		}
		$out = array();
		foreach ( $data as $key => $value ) {
			if ( ! is_string( $key ) || ! self::shown_error_key( $key ) ) {
				continue;
			}
			if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) || ( is_string( $value ) && strlen( $value ) <= 200 ) ) {
				$out[ $key ] = $value;
			} elseif ( is_array( $value ) && array_is_list( $value ) && count( $value ) <= 20 ) {
				$short = array_filter(
					$value,
					static function ( $v ) {
						return is_int( $v ) || is_float( $v ) || is_bool( $v ) || ( is_string( $v ) && strlen( $v ) <= 100 );
					}
				);
				if ( count( $short ) === count( $value ) ) {
					$out[ $key ] = $value;
				}
			}
		}
		return $out;
	}

	/**
	 * Coerces a tool result into a JSON object, leaving anything already
	 * object-shaped untouched.
	 *
	 * Associative arrays and objects pass through unchanged, which is what the
	 * overwhelming majority of abilities return. Lists, scalars and null are
	 * wrapped in a `data` key. `WP_Error` is returned untouched so the adapter's
	 * error handling still sees it.
	 *
	 * Note that PHP cannot distinguish an empty list from an empty map, so
	 * `array()` is wrapped too. That is deliberate: unwrapped it serialises to
	 * `[]`, which is exactly the invalid shape this guards against.
	 *
	 * @since 3.6.1
	 *
	 * @param mixed $result The raw ability result.
	 * @return mixed
	 */
	public static function normalize_result( $result ) {
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// Already a JSON object: a string-keyed array, or any object that is not
		// an error. Leave the shape the ability intended.
		if ( is_array( $result ) && ! array_is_list( $result ) ) {
			return $result;
		}
		if ( is_object( $result ) ) {
			return $result;
		}

		return array( 'data' => $result );
	}

	/**
	 * Whether to emit OpenAI-strict-compatible tool schemas. OFF by default;
	 * opt-in via the Connection-tab toggle or the `emcp_tools_strict_schemas`
	 * filter. (GitHub #42)
	 *
	 * @since 2.1.0
	 *
	 * @return bool
	 */
	public static function use_strict_schemas(): bool {
		$enabled = '1' === (string) get_option( self::STRICT_OPTION, '0' );
		return (bool) apply_filters( self::STRICT_OPTION, $enabled );
	}

	/**
	 * Recursively removes empty strings from enum arrays and keeps empty
	 * `properties` as a JSON object. (Gemini / Antigravity compatibility, #21)
	 *
	 * @since 2.1.0 (extracted from emcp_tools_sanitize_schema, since 1.4.3)
	 *
	 * @param array $schema A JSON Schema array.
	 * @return array
	 */
	public static function sanitize( array $schema ): array {
		if ( isset( $schema['enum'] ) && is_array( $schema['enum'] ) ) {
			$schema['enum'] = array_values(
				array_filter(
					$schema['enum'],
					static function ( $value ) {
						return '' !== $value;
					}
				)
			);
			if ( empty( $schema['enum'] ) ) {
				unset( $schema['enum'] );
			}
		}

		if ( isset( $schema['properties'] ) && is_array( $schema['properties'] ) ) {
			if ( empty( $schema['properties'] ) ) {
				$schema['properties'] = new \stdClass();
			} else {
				foreach ( $schema['properties'] as $key => $prop ) {
					if ( is_array( $prop ) ) {
						$schema['properties'][ $key ] = self::sanitize( $prop );
					}
				}
			}
		}

		if ( isset( $schema['items'] ) && is_array( $schema['items'] ) ) {
			$schema['items'] = self::sanitize( $schema['items'] );
		}

		foreach ( array( 'allOf', 'oneOf', 'anyOf' ) as $keyword ) {
			if ( isset( $schema[ $keyword ] ) && is_array( $schema[ $keyword ] ) ) {
				foreach ( $schema[ $keyword ] as $i => $sub ) {
					if ( is_array( $sub ) ) {
						$schema[ $keyword ][ $i ] = self::sanitize( $sub );
					}
				}
			}
		}

		return $schema;
	}

	/**
	 * Rewrites a JSON Schema to satisfy OpenAI strict function-calling: every
	 * property required, originally-optional properties nullable, and objects
	 * with declared properties get additionalProperties:false. Free-form objects
	 * (no declared properties) are left untouched. (GitHub #42)
	 *
	 * @since 2.1.0 (extracted from emcp_tools_strictify_schema)
	 *
	 * @param array $schema A JSON Schema array.
	 * @return array
	 */
	public static function strictify( array $schema ): array {
		if ( isset( $schema['properties'] ) && is_array( $schema['properties'] ) && ! empty( $schema['properties'] ) ) {
			$required = ( isset( $schema['required'] ) && is_array( $schema['required'] ) ) ? $schema['required'] : array();
			$keys     = array();

			foreach ( $schema['properties'] as $key => $prop ) {
				$keys[] = $key;
				if ( ! is_array( $prop ) ) {
					continue;
				}
				if ( ! in_array( $key, $required, true ) ) {
					$prop = self::make_nullable( $prop );
				}
				$schema['properties'][ $key ] = self::strictify( $prop );
			}

			$schema['required']             = array_values( $keys );
			$schema['additionalProperties'] = false;
		}

		if ( isset( $schema['items'] ) && is_array( $schema['items'] ) ) {
			$schema['items'] = self::strictify( $schema['items'] );
		}

		foreach ( array( 'allOf', 'oneOf', 'anyOf' ) as $keyword ) {
			if ( isset( $schema[ $keyword ] ) && is_array( $schema[ $keyword ] ) ) {
				foreach ( $schema[ $keyword ] as $i => $sub ) {
					if ( is_array( $sub ) ) {
						$schema[ $keyword ][ $i ] = self::strictify( $sub );
					}
				}
			}
		}

		return $schema;
	}

	/**
	 * Makes a single property schema nullable (so strict mode can list it in
	 * `required` while still allowing it to be omitted as null).
	 *
	 * @since 2.1.0 (extracted from emcp_tools_make_schema_nullable)
	 *
	 * @param array $prop A property schema.
	 * @return array
	 */
	public static function make_nullable( array $prop ): array {
		if ( isset( $prop['type'] ) ) {
			if ( is_string( $prop['type'] ) && 'null' !== $prop['type'] ) {
				$prop['type'] = array( $prop['type'], 'null' );
			} elseif ( is_array( $prop['type'] ) && ! in_array( 'null', $prop['type'], true ) ) {
				$prop['type'][] = 'null';
			}
		}
		if ( isset( $prop['enum'] ) && is_array( $prop['enum'] ) && ! in_array( null, $prop['enum'], true ) ) {
			$prop['enum'][] = null;
		}
		return $prop;
	}
}

if ( ! function_exists( 'emcp_tools_register_ability' ) ) {
	/**
	 * Back-compat global shim: the public ability-registration entry point used
	 * by every ability class. Forwards to EMCP_Tools_Schema_Compat::register_ability().
	 *
	 * @since 1.4.3
	 *
	 * @param string $name The ability name.
	 * @param array  $args The ability arguments.
	 * @return mixed
	 */
	function emcp_tools_register_ability( string $name, array $args ) {
		return EMCP_Tools_Schema_Compat::register_ability( $name, $args );
	}
}
