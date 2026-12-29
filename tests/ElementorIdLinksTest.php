<?php
/** Ticket 218: links Elementor stores as a post ID. */

class ElementorIdLinksTest extends \PHPUnit\Framework\TestCase {

	public function test_only_ids_in_use_as_a_link_count(): void {
		$out = shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/fixtures/elementor-id-links.php' ) );
		$this->assertSame(
			array( 'list items[0].existing_page 11', 'pick existing_link 21', 'tag link 31', 'media link 32', 'atom link 41', 'atomtag link 44' ),
			json_decode( (string) $out, true ),
			(string) $out
		);
	}
}
