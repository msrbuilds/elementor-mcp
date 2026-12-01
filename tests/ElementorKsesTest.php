<?php
/**
 * Security review 2026-12-01: Elementor writes by a user without unfiltered_html go through
 * wp_kses_post on every value, as Elementor's own Document::save() does, also on EMCP's direct
 * meta write (CLI, REST, a dropped widget), which skips that save.
 *
 * @package EMCP_Tools\Tests
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/class-elementor-kses.php';

final class ElementorKsesTest extends TestCase {

	protected function setUp(): void {
		// Stands in for wp_kses_post(): removes scripts and event handler attributes.
		EMCP_Tools_Elementor_Kses::use_kses(
			static function ( string $html ): string {
				$html = (string) preg_replace( '#<script\b[^>]*>.*?</script>#is', '', $html );
				return (string) preg_replace( '#\son[a-z]+=("[^"]*"|\'[^\']*\'|[^\s>]*)#i', '', $html );
			}
		);
	}

	protected function tearDown(): void {
		EMCP_Tools_Elementor_Kses::use_kses( null );
		$GLOBALS['emcp_test']['caps'] = array();
	}

	private function tree(): array {
		return array(
			array(
				'id'       => 'a1',
				'elType'   => 'container',
				'settings' => array( 'padding' => array( 'top' => '10' ) ),
				'elements' => array(
					array(
						'id'         => 'b2',
						'elType'     => 'widget',
						'widgetType' => 'html',
						'settings'   => array( 'html' => '<p onclick="x()">Hi</p><script>alert(1)</script>', 'count' => 3 ),
						'elements'   => array(),
					),
				),
			),
		);
	}

	public function test_without_unfiltered_html_every_value_is_filtered(): void {
		$GLOBALS['emcp_test']['caps'] = array( 'edit_posts' );
		$out = EMCP_Tools_Elementor_Kses::filter( $this->tree() );
		$this->assertSame( '<p>Hi</p>', $out[0]['elements'][0]['settings']['html'] );
		$this->assertSame( 3, $out[0]['elements'][0]['settings']['count'], 'non-strings are kept' );
		$this->assertSame( 'html', $out[0]['elements'][0]['widgetType'] );
	}

	public function test_with_unfiltered_html_nothing_changes(): void {
		$GLOBALS['emcp_test']['caps'] = array( 'edit_posts', 'unfiltered_html' );
		$this->assertSame( $this->tree(), EMCP_Tools_Elementor_Kses::filter( $this->tree() ) );
	}

	public function test_both_save_paths_use_it(): void {
		$src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-elementor-data.php' );
		$this->assertSame( 2, substr_count( $src, 'EMCP_Tools_Elementor_Kses::filter(' ), 'save_page_data and save_page_settings' );
	}
}
