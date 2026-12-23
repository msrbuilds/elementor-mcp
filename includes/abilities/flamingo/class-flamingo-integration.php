<?php
/** Pro-only Flamingo tools. */
defined( 'ABSPATH' ) || exit;

final class EMCP_Tools_Flamingo_Integration {

	public static function operations(): array {
		$ops = array( 'status' => array( 'read', '', array(), array() ) );
		foreach ( array( 'list-messages', 'list-contacts' ) as $op ) {
			$ops[ $op ] = array( 'read', '', array( 'page', 'per_page', 'status' ), array() ); }
		$ops['list-channels'] = array( 'read', '', array( 'page', 'per_page' ), array() );
		foreach ( array( 'get-message', 'get-contact' ) as $op ) {
			$ops[ $op ] = array( 'read', '', array( 'id', 'include_details' ), array( 'id' ) ); }
		foreach ( array( 'spam', 'unspam', 'trash', 'restore' ) as $op ) {
			$ops[ $op ] = array( 'write', '', array( 'id', 'version' ), array( 'id', 'version' ) ); }
		return $ops;
	}
	public static function fields(): array {
		return array(
			'id'              => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'page'            => array(
				'type'    => 'integer',
				'minimum' => 0,
				'maximum' => 10000,
			),
			'per_page'        => array(
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => 100,
			),
			'version'         => array(
				'type'    => 'string',
				'pattern' => '^[a-f0-9]{64}$',
			),
			'status'          => array(
				'type' => 'string',
				'enum' => array( 'publish', 'flamingo-spam', 'trash' ),
			),
			'include_details' => array( 'type' => 'boolean' ),
			'confirm'         => array( 'type' => 'boolean' ),
			'dry_run'         => array( 'type' => 'boolean' ),
		);
	}
	public static function operation_schema( string $name ): array {
		$op       = self::operations()[ $name ];
		$fields   = $op[2];
		$required = $op[3];
		if ( 'write' === $op[0] ) {
			$fields     = array_merge( $fields, array( 'confirm', 'dry_run' ) );
			$required[] = 'confirm'; }
		return array(
			'type'                 => 'object',
			'properties'           => array_intersect_key( self::fields(), array_flip( $fields ) ),
			'required'             => $required,
			'additionalProperties' => false,
		);
	}

	public function get_ability_names(): array {
		return array( 'emcp-tools/flamingo-read', 'emcp-tools/flamingo-write' );
	}

	public function register(): void {
		foreach ( array( 'read', 'write' ) as $mode ) {
			emcp_tools_register_ability(
				'emcp-tools/flamingo-' . $mode,
				array(
					'label'               => 'Flamingo ' . ucfirst( $mode ),
					'description'         => 'read' === $mode
						? __( 'Read permitted native messages, contacts and channels. Personal fields are opt-in for single reads; internal request and spam-provider metadata is omitted. Call without an operation for schemas.', 'emcp-tools' )
						: __( 'Moderate native messages as spam or not spam, trash or restore. Requires confirm:true and current version. Supports status undo while retaining native audit trails. Messages with Akismet payloads require native moderation. No permanent deletion. Writes default off.', 'emcp-tools' ),
					'category'            => 'emcp-tools',
					'permission_callback' => array( $this, 'permission' ),
					'execute_callback'    => array( $this, 'run_' . $mode ),
					'input_schema'        => array(
						'type'                 => 'object',
						'properties'           => array(
							'operation' => array( 'type' => 'string' ),
							'arguments' => array(
								'type'                 => 'object',
								'properties'           => self::fields(),
								'additionalProperties' => false,
							),
						),
						'additionalProperties' => false,
					),
					'meta'                => array(
						'show_in_rest' => true,
						'annotations'  => array(
							'readonly'    => 'read' === $mode,
							'destructive' => 'write' === $mode,
							'idempotent'  => 'read' === $mode,
						),
					),
				)
			);
		}
	}

	public function permission(): bool {
		return EMCP_Tools_Flamingo_Api::allowed(); }
	public function run_read( $input ) {
		return $this->run( 'read', $input ); }
	public function run_write( $input ) {
		return $this->run( 'write', $input ); }

	private function run( string $mode, $input ) {
		if ( ! $this->permission() ) {
			return EMCP_Tools_Flamingo_Api::error( 'forbidden', __( 'Administrator access is required.', 'emcp-tools' ) ); }
		if ( in_array( 'emcp-tools/flamingo-' . $mode, (array) get_option( 'emcp_tools_disabled_tools', array() ), true ) ) {
			return EMCP_Tools_Flamingo_Api::error( 'tool_disabled', __( 'Enable this tool in EMCP Tools first.', 'emcp-tools' ) );
		}
		if ( ! is_array( $input ) || array_diff( array_keys( $input ), array( 'operation', 'arguments' ) ) || ( isset( $input['operation'] ) && ! is_string( $input['operation'] ) ) || ( isset( $input['arguments'] ) && ! is_array( $input['arguments'] ) ) ) {
			return EMCP_Tools_Flamingo_Api::error( 'invalid_input', __( 'Expected an operation and an arguments object.', 'emcp-tools' ) );
		}
		$ready = EMCP_Tools_Flamingo_Api::ready();
		if ( is_wp_error( $ready ) ) {
			return $ready; }
		$name = $input['operation'] ?? '';
		$ops  = self::operations();
		if ( '' === $name ) {
			$catalog = array();
			foreach ( $ops as $key => $op ) {
				if ( $mode === $op[0] && EMCP_Tools_Flamingo_Api::allowed() ) {
					$catalog[ $key ] = self::operation_schema( $key ); }
			}
			return array( 'operations' => $catalog );
		}
		if ( ! isset( $ops[ $name ] ) || $mode !== $ops[ $name ][0] ) {
			return EMCP_Tools_Flamingo_Api::error( 'unknown_operation', __( 'Call without an operation to discover supported operations.', 'emcp-tools' ) ); }
		if ( ! EMCP_Tools_Flamingo_Api::allowed() ) {
			return EMCP_Tools_Flamingo_Api::error( 'forbidden', __( 'Flamingo permission denied.', 'emcp-tools' ) ); }
		$args = $input['arguments'] ?? array();
		// Strict transports add null placeholders for optional union fields. Empty strings remain intentional values.
		$args  = array_filter(
			$args,
			static function ( $value ) {
				return null !== $value;
			}
		);
		$valid = rest_validate_value_from_schema( $args, self::operation_schema( $name ), 'arguments' );
		if ( is_wp_error( $valid ) ) {
			return $valid; }
		// WordPress schema validation permits numeric strings. This contract requires actual integers and booleans.
		foreach ( $args as $key => $value ) {
			$type = self::fields()[ $key ]['type'] ?? '';
			if ( ( 'integer' === $type && ! is_int( $value ) ) || ( 'boolean' === $type && ! is_bool( $value ) ) ) {
				return EMCP_Tools_Flamingo_Api::error( 'invalid_input', __( 'Use typed integer and boolean arguments.', 'emcp-tools' ) ); }
		}
		if ( 'read' === $mode ) {
			return EMCP_Tools_Flamingo_Api::read( $name, $args ); }
		if ( true !== $args['confirm'] ) {
			return EMCP_Tools_Flamingo_Api::error( 'confirm_required', __( 'Writes require confirm:true.', 'emcp-tools' ) ); }
		return EMCP_Tools_Flamingo_Writer::write( $name, $args );
	}
}
