<?php
/** Native Flamingo reads with per-object authorization and minimized metadata. */
defined( 'ABSPATH' ) || exit;
final class EMCP_Tools_Flamingo_Api {
	/** Oldest qualified release. Later releases in the same major series are accepted (#211). */
	public const TESTED_VERSION = '2.6.4';
	public static function active(): bool {
		return defined( 'FLAMINGO_VERSION' ) && class_exists( 'Flamingo_Inbound_Message' ) && class_exists( 'Flamingo_Contact' ); }
	public static function allowed(): bool {
		return current_user_can( 'manage_options' ) && current_user_can( 'flamingo_edit_inbound_messages' ); }
	public static function error( string $code, string $message ): WP_Error {
		return new WP_Error( $code, $message ); }
	public static function ready() {
		return ! self::active() ? self::error( 'plugin_inactive', 'Activate Flamingo first.' ) : ( EMCP_Tools_Version_Gate::accepts( FLAMINGO_VERSION, self::TESTED_VERSION ) ? true : self::error( 'unsupported_version', EMCP_Tools_Version_Gate::message( 'Flamingo', self::TESTED_VERSION ) ) ); }
	public static function object( int $id, bool $contact = false ) {
		clean_post_cache( $id );
		$post = get_post( $id );
		$type = $contact ? 'flamingo_contact' : 'flamingo_inbound';
		if ( ! $post || $type !== $post->post_type ) {
			return self::error( 'not_found', 'Native object not found.' ); }
		if ( ! current_user_can( $contact ? 'flamingo_edit_contact' : 'flamingo_edit_inbound_message', $id ) ) {
			return self::error( 'forbidden', 'Native object permission denied.' ); }
		return $contact ? new Flamingo_Contact( $id ) : new Flamingo_Inbound_Message( $id );
	}
	public static function hash( int $id ): string {
		clean_post_cache( $id );
		$terms = wp_get_object_terms( $id, 'flamingo_inbound_channel', array( 'fields' => 'all' ) );
		return hash( 'sha256', serialize( array( get_post( $id ), get_post_meta( $id ), is_wp_error( $terms ) ? array() : $terms ) ) );
	}
	private static function row( $object, bool $details, bool $contact ): array {
		$id  = $object->id();
		$row = array(
			'id'     => $id,
			'status' => get_post_status( $id ),
			'date'   => get_post_field( 'post_date', $id ),
		);
		if ( $contact ) {
			if ( $details ) {
				$row += array(
					'name'  => $object->name,
					'email' => $object->email,
				);
			} return $row; }
		$row += array(
			'subject' => $object->subject,
			'channel' => $object->channel,
			'version' => self::hash( $id ),
		);
		if ( $details ) {
			$row['fields'] = self::public_fields( (array) $object->fields ); }
		return $row;
	}
	/** Third-party form providers may store nested fields. Redact at every level. */
	public static function public_fields( array $fields, int $depth = 0 ): array {
		if ( $depth >= 10 ) {
			return array(); }
		$out = array();
		foreach ( $fields as $key => $value ) {
			if ( preg_match( '/pass|secret|token|auth|credit|card|cvv|api.?key/i', (string) $key ) ) {
				continue; }
			if ( is_array( $value ) ) {
				$out[ $key ] = self::public_fields( $value, $depth + 1 ); } elseif ( is_scalar( $value ) || null === $value ) {
				$out[ $key ] = $value; }
		}
		return $out;
	}
	public static function read( string $operation, array $args ) {
		if ( 'status' === $operation ) {
			return array(
				'version'       => FLAMINGO_VERSION,
				'cf7_active'    => defined( 'WPCF7_VERSION' ),
				'trash_enabled' => (bool) EMPTY_TRASH_DAYS,
			); }
		if ( 'list-channels' === $operation ) {
			if ( ! current_user_can( 'flamingo_edit_options' ) ) {
				return self::error( 'forbidden', 'Native channel permission denied.' ); }
			$terms = get_terms(
				array(
					'taxonomy'   => 'flamingo_inbound_channel',
					'hide_empty' => false,
					'number'     => $args['per_page'] ?? 20,
					'offset'     => ( $args['page'] ?? 0 ) * ( $args['per_page'] ?? 20 ),
				)
			);
			if ( is_wp_error( $terms ) ) {
				return $terms; }
			return array(
				'items' => array_map(
					static function ( $term ) {
						return array(
							'id'   => $term->term_id,
							'slug' => $term->slug,
							'name' => $term->name,
						);
					},
					$terms
				),
			);
		}
		$contact = false !== strpos( $operation, 'contact' );
		if ( $contact && ! current_user_can( 'flamingo_edit_contacts' ) ) {
			return self::error( 'forbidden', 'Native contact permission denied.' ); }
		if ( 0 === strpos( $operation, 'get-' ) ) {
			$object = self::object( $args['id'], $contact );
			return is_wp_error( $object ) ? $object : self::row( $object, ! empty( $args['include_details'] ), $contact ); }
		$type   = $contact ? 'flamingo_contact' : 'flamingo_inbound';
		$status = $args['status'] ?? 'publish';
		$query  = array(
			'post_type'      => $type,
			'post_status'    => $status,
			'posts_per_page' => 5001,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'orderby'        => 'ID',
			'order'          => 'DESC',
		);
		$ids    = get_posts( $query );
		if ( count( $ids ) > 5000 ) {
			return self::error( 'scope_too_large', 'This permission-filtered list exceeds the supported bound.' ); }
		$ids = array_values(
			array_filter(
				$ids,
				static function ( $id ) use ( $contact ) {
					return current_user_can( $contact ? 'flamingo_edit_contact' : 'flamingo_edit_inbound_message', $id );
				}
			)
		);
		if ( ! $ids ) {
			return array(
				'items' => array(),
				'total' => 0,
			); }
		$class   = $contact ? 'Flamingo_Contact' : 'Flamingo_Inbound_Message';
		$objects = $class::find(
			array(
				'post__in'       => $ids,
				'post_status'    => $status,
				'posts_per_page' => $args['per_page'] ?? 20,
				'offset'         => ( $args['page'] ?? 0 ) * ( $args['per_page'] ?? 20 ),
				'orderby'        => 'ID',
				'order'          => 'DESC',
			)
		);
		$total   = $class::count();
		$rows    = array();
		foreach ( $objects as $object ) {
			$rows[] = self::row( $object, false, $contact ); }
		return array(
			'items' => $rows,
			'total' => $total,
		);
	}
}
