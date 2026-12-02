<?php
/**
 * cloud-config-deploy may switch tools off, but never switch on a tool that ships off by
 * default (write-file, run-wp-cli, PHP snippets...): that stays a wp-admin action (security
 * report 2026-12-02, finding 5).
 *
 * @package EMCP_Tools\Tests
 */

namespace EMCP_Tools\Tests;

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/cloud/class-config-deployment.php';

final class ConfigDeployEnableGuardTest extends TestCase {

	private const OFF = array( 'emcp-tools/write-file', 'emcp-tools/run-wp-cli', 'emcp-tools/create-php-snippet' );

	public function test_disabling_more_tools_is_allowed(): void {
		$this->assertSame( array(), \EMCP_Tools_Config_Deployment::refused_enables( array( 'emcp-tools/write-file' ), array( 'emcp-tools/write-file', 'emcp-tools/list-posts' ), self::OFF ) );
	}

	public function test_enabling_a_default_off_tool_is_refused(): void {
		$this->assertSame(
			array( 'emcp-tools/run-wp-cli', 'emcp-tools/write-file' ),
			\EMCP_Tools_Config_Deployment::refused_enables( array( 'emcp-tools/write-file', 'emcp-tools/run-wp-cli', 'emcp-tools/list-posts' ), array(), self::OFF )
		);
	}

	public function test_enabling_an_ordinary_tool_is_allowed(): void {
		$this->assertSame( array(), \EMCP_Tools_Config_Deployment::refused_enables( array( 'emcp-tools/list-posts' ), array(), self::OFF ) );
	}

	public function test_a_default_off_tool_already_on_may_stay_on(): void {
		$this->assertSame( array(), \EMCP_Tools_Config_Deployment::refused_enables( array(), array(), self::OFF ) );
	}
}
