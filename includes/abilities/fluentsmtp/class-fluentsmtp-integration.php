<?php
/** Pro-only FluentSMTP tools. */
defined( 'ABSPATH' ) || exit;

final class EMCP_Tools_Fluentsmtp_Integration {

	public static function operations(): array {
		return array(
			'status'           => array( 'read', '', array(), array() ),
			'list-connections' => array( 'read', '', array(), array() ),
			'routing'          => array( 'read', '', array(), array() ),
			'health'           => array( 'read', '', array(), array() ),
			'list-logs'        => array( 'read', '', array( 'page', 'per_page', 'status' ), array() ),
			'get-log'          => array( 'read', '', array( 'id' ), array( 'id' ) ),
			'test-status'      => array( 'read', '', array( 'request_id' ), array( 'request_id' ) ),
			'send-test'        => array( 'write', '', array( 'request_id', 'recipient', 'connection_id' ), array( 'request_id', 'recipient', 'connection_id' ) ),
		);
	}
	public static function fields(): array {
		return array(
			'connection_id' => array(
				'type'    => 'string',
				'pattern' => '^[a-f0-9]{32}$',
			),
			'id'            => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'page'          => array(
				'type'    => 'integer',
				'minimum' => 0,
				'maximum' => 10000,
			),
			'per_page'      => array(
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => 100,
			),
			'status'        => array(
				'type' => 'string',
				'enum' => array( 'sent', 'failed', 'pending' ),
			),
			'request_id'    => array(
				'type'    => 'string',
				'pattern' => '^[a-fA-F0-9]{8}-[a-fA-F0-9]{4}-4[a-fA-F0-9]{3}-[89aAbB][a-fA-F0-9]{3}-[a-fA-F0-9]{12}$',
			),
			'recipient'     => array(
				'type'      => 'string',
				'format'    => 'email',
				'maxLength' => 254,
			),
			'confirm'       => array( 'type' => 'boolean' ),
			'dry_run'       => array( 'type' => 'boolean' ),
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
		return array( 'emcp-tools/fluentsmtp-read', 'emcp-tools/fluentsmtp-write' );
	}

	public function register(): void {
		foreach ( array( 'read', 'write' ) as $mode ) {
			emcp_tools_register_ability(
				'emcp-tools/fluentsmtp-' . $mode,
				array(
					'label'               => 'FluentSMTP ' . ucfirst( $mode ),
					'description'         => 'read' === $mode
						? __( 'Read redacted connections, routing, stored health, bounded log metadata and actor-owned test receipts. No passwords, tokens, bodies or raw options. Call without an operation for schemas.', 'emcp-tools' )
						: __( 'Send one native test email through a configured connection_id with confirm:true and a unique request_id. Repeated IDs never resend, including unknown outcomes. Sending is irreversible and defaults off. Accepted means transport acceptance, not inbox delivery.', 'emcp-tools' ),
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
		return EMCP_Tools_Fluentsmtp_Api::allowed(); }
	public function run_read( $input ) {
		return $this->run( 'read', $input ); }
	public function run_write( $input ) {
		return $this->run( 'write', $input ); }

	private function run( string $mode, $input ) {
		if ( ! $this->permission() ) {
			return EMCP_Tools_Fluentsmtp_Api::error( 'forbidden', __( 'Administrator access is required.', 'emcp-tools' ) ); }
		if ( in_array( 'emcp-tools/fluentsmtp-' . $mode, (array) get_option( 'emcp_tools_disabled_tools', array() ), true ) ) {
			return EMCP_Tools_Fluentsmtp_Api::error( 'tool_disabled', __( 'Enable this tool in EMCP Tools first.', 'emcp-tools' ) );
		}
		if ( ! is_array( $input ) || array_diff( array_keys( $input ), array( 'operation', 'arguments' ) ) || ( isset( $input['operation'] ) && ! is_string( $input['operation'] ) ) || ( isset( $input['arguments'] ) && ! is_array( $input['arguments'] ) ) ) {
			return EMCP_Tools_Fluentsmtp_Api::error( 'invalid_input', __( 'Expected an operation and an arguments object.', 'emcp-tools' ) );
		}
		$ready = EMCP_Tools_Fluentsmtp_Api::ready();
		if ( is_wp_error( $ready ) ) {
			return $ready; }
		$name = $input['operation'] ?? '';
		$ops  = self::operations();
		if ( '' === $name ) {
			$catalog = array();
			foreach ( $ops as $key => $op ) {
				if ( $mode === $op[0] && EMCP_Tools_Fluentsmtp_Api::allowed() ) {
					$catalog[ $key ] = self::operation_schema( $key ); }
			}
			return array( 'operations' => $catalog );
		}
		if ( ! isset( $ops[ $name ] ) || $mode !== $ops[ $name ][0] ) {
			return EMCP_Tools_Fluentsmtp_Api::error( 'unknown_operation', __( 'Call without an operation to discover supported operations.', 'emcp-tools' ) ); }
		if ( ! EMCP_Tools_Fluentsmtp_Api::allowed() ) {
			return EMCP_Tools_Fluentsmtp_Api::error( 'forbidden', __( 'FluentSMTP permission denied.', 'emcp-tools' ) ); }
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
				return EMCP_Tools_Fluentsmtp_Api::error( 'invalid_input', __( 'Use typed integer and boolean arguments.', 'emcp-tools' ) ); }
		}
		if ( 'read' === $mode ) {
			return EMCP_Tools_Fluentsmtp_Api::read( $name, $args ); }
		if ( true !== $args['confirm'] ) {
			return EMCP_Tools_Fluentsmtp_Api::error( 'confirm_required', __( 'Writes require confirm:true.', 'emcp-tools' ) ); }
		return EMCP_Tools_Fluentsmtp_Api::write( $name, $args );
	}
}
