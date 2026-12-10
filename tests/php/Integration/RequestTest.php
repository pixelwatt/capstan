<?php
/**
 * Shows that a new request, in a process of its own, loads the site it is sent to.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Integration;

use Capstan\Tests\Integration\Support\Request;

/**
 * A check of the stand-in for a new request, which other tests depend on: it loads the four plugins
 * on the site it is sent to, and its WP-CLI stand-in records commands.
 */
final class RequestTest extends CommittingTestCase {

	/**
	 * The request loads the first site, with the test addon, quietly.
	 */
	public function test_a_request_loads_the_first_site(): void {
		$found = Request::run( 'test-addon', '/', 'local', true );

		$this->assertSame( Sites::first(), $found['blog'] );
		$this->assertTrue( $found['loaded'] );
		$this->assertSame( 'local', $found['environment'] );
		$this->assertSame( '', $found['noise'], 'WordPress printed nothing while it loaded.' );
	}

	/**
	 * On multisite the request loads the site at the path it is sent to.
	 */
	public function test_a_request_loads_the_second_site(): void {
		$second = $this->second_site();

		$this->assertSame( $second, Request::run( 'schema', Sites::SECOND_PATH )['blog'] );
	}

	/**
	 * Without WP-CLI there is no WP_CLI class, and so no commands to report.
	 */
	public function test_a_request_without_wp_cli_has_no_commands(): void {
		$this->assertNull( Request::run( 'test-addon' )['commands'] );
	}
}
