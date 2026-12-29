<?php
/**
 * EMCP_Tools_Elementor_Id_Links on a page with links that count and links that do not,
 * with a small stand-in for Elementor's widgets. Prints the links as JSON.
 *
 * @package EMCP_Tools
 */

// phpcs:disable

namespace Elementor {
	class Plugin { public static $instance; }
}

namespace {
	define( 'ABSPATH', __DIR__ . '/' );
	function wp_json_encode( $v ) { return json_encode( $v ); }
	require dirname( __DIR__, 2 ) . '/includes/redirects/class-elementor-id-links.php';

	class EMCP_Test_Widget {
		private $data;
		public function __construct( $data ) { $this->data = $data; }
		public function get_controls() {
			$when = static function ( $c ) { return array( 'condition' => $c ); };
			$pick = array( 'type' => 'premium-post-filter', 'multiple' => false );
			if ( 'premium-icon-list' === $this->data['widgetType'] ) {
				return array( 'items' => array( 'name' => 'items', 'type' => 'repeater', 'fields' => array(
					array( 'name' => 'link_select', 'type' => 'select' ),
					array( 'name' => 'link', 'type' => 'url' ) + $when( array( 'link_select' => 'url' ) ),
					array( 'name' => 'existing_page', ) + $pick + $when( array( 'link_select' => 'existing_page' ) ),
				) ) );
			}
			return array(
				'mode'            => array( 'name' => 'mode', 'type' => 'select' ),
				'link'            => array( 'name' => 'link', 'type' => 'url' ) + $when( array( 'mode' => 'url' ) ),
				'existing_link'   => array( 'name' => 'existing_link' ) + $pick + $when( array( 'mode' => 'link' ) ),
				'existing_number' => array( 'name' => 'existing_number', 'type' => 'number' ),
				'posts'           => array( 'name' => 'posts', 'type' => 'premium-post-filter', 'multiple' => true ),
			);
		}
		public function get_settings() {
			$s = $this->data['settings'];
			foreach ( $s['items'] ?? array() as $i => $row ) { $s['items'][ $i ] += array( 'link_select' => 'url' ); }
			return $s + array( 'mode' => 'url' );
		}
		public function is_control_visible( $control, $values, $controls ) {
			foreach ( $control['condition'] ?? array() as $k => $v ) { if ( ( $values[ $k ] ?? null ) !== $v ) { return false; } }
			return true;
		}
	}
	\Elementor\Plugin::$instance = (object) array( 'elements_manager' => new class() {
		public function create_element_instance( $data ) {
			if ( 'broken' === $data['widgetType'] ) { throw new RuntimeException( 'x' ); }
			return 'gone' === $data['widgetType'] ? null : new EMCP_Test_Widget( $data );
		}
	} );

	$tag = static function ( $settings, $name = 'internal-url' ) { return '[elementor-tag id="a1" name="' . $name . '" settings="' . rawurlencode( json_encode( $settings ) ) . '"]'; };
	$w   = static function ( $id, $type, $settings ) { return array( 'id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => array() ); };
	$to  = static function ( $destination, $extra = array() ) { return array( 'link' => array( '$$type' => 'link', 'value' => array( 'destination' => $destination ) ) + $extra ); };
	$num = static function ( $n ) { return array( '$$type' => 'number', 'value' => $n ); };

	$tree = array( array( 'id' => 'c', 'elType' => 'container', 'settings' => array(), 'elements' => array(
		$w( 'list', 'premium-icon-list', array( 'items' => array(
			array( 'link_select' => 'existing_page', 'existing_page' => '11' ),
			array( 'existing_page' => '12' ),                                  // Default mode is url: left over.
			array( 'link_select' => 'url', 'existing_page' => '13' ),          // Switched back: left over.
			array( 'link_select' => 'existing_page', 'existing_page' => '' ),
		) ) ),
		$w( 'pick', 'premium-addon-button', array( 'mode' => 'link', 'existing_link' => 21, 'existing_number' => 22, 'posts' => array( 23 ) ) ),
		$w( 'left', 'premium-addon-button', array( 'mode' => 'url', 'existing_link' => 24 ) ),
		$w( 'alien', 'other-button', array( 'mode' => 'link', 'existing_link' => 25 ) ),
		$w( 'tag', 'button', array( '__dynamic__' => array( 'link' => $tag( array( 'type' => 'post', 'post_id' => '31' ) ) ) ) ),
		$w( 'media', 'button', array( '__dynamic__' => array( 'link' => $tag( array( 'type' => 'attachment', 'attachment_id' => 32, 'post_id' => 99 ) ) ) ) ),
		$w( 'term', 'button', array( '__dynamic__' => array( 'link' => $tag( array( 'type' => 'taxonomy', 'taxonomy_id' => 33 ) ) ) ) ),
		$w( 'othertag', 'button', array( '__dynamic__' => array( 'link' => $tag( array( 'type' => 'post', 'post_id' => 34 ), 'popup' ) ) ) ),
		$w( 'gone', 'gone', array( 'existing_link' => 35 ) ),
		$w( 'broken', 'broken', array( 'existing_link' => 36 ) ),
		$w( 'atom', 'e-button', $to( array( '$$type' => 'query', 'value' => array( 'id' => $num( 41 ) ) ) ) ),
		$w( 'atomurl', 'e-button', $to( array( '$$type' => 'url', 'value' => 'https://x.test/42' ) ) ),
		$w( 'atomoff', 'e-button', $to( array( '$$type' => 'query', 'value' => array( 'id' => $num( 43 ) ) ), array( 'disabled' => true ) ) ),
		$w( 'atomtag', 'e-button', $to( array( '$$type' => 'dynamic', 'value' => array( 'name' => 'internal-url', 'settings' => array( 'type' => array( '$$type' => 'string', 'value' => 'post' ), 'post_id' => array( '$$type' => 'query', 'value' => array( 'id' => $num( 44 ) ) ) ) ) ) ) ),
	) ) );
	echo json_encode( array_map( static function ( $l ) { return $l['element_id'] . ' ' . $l['setting'] . ' ' . $l['target']; }, EMCP_Tools_Elementor_Id_Links::in_tree( $tree ) ) );
}
