<?php
/**
 * Tests for the guard that keeps the test addon off a live site.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Integration\TestAddon;

use Capstan\Tests\Integration\CommittingTestCase;
use Capstan\Tests\Integration\Support\Request;

/**
 * Settled before building, on issue 2, the guard:
 *
 * - a. The test addon loads only where WordPress reports "local". "development", "staging" and
 *   "production" are refused.
 * - b. Callers and the seed have no address on the web: WP-CLI commands only.
 * - d. Where it is refused, it is switched off as decision 77 means it: it stays active as a plugin,
 *   registers nothing and adds no command, and people who can manage plugins see a notice that says
 *   it does nothing on this site and should be deleted.
 *
 * The test addon decides once, when its file loads, so each case is a new request.
 */
final class GuardTest extends CommittingTestCase {

	/**
	 * On a local site, loaded as WP-CLI loads it, the test addon adds its command.
	 */
	public function test_on_a_local_site_the_command_is_added(): void {
		$found = Request::run( 'test-addon', '/', 'local', true );

		$this->assertSame( 'local', $found['environment'] );
		$this->assertContains( 'capstan-test', $found['commands'] );
		$this->assertNotContains( 'admin_notices', $found['hooks'], 'No notice that it is switched off.' );
	}

	/**
	 * Anywhere else it adds no command, registers nothing but its notice, and stays active.
	 *
	 * @dataProvider refused
	 * @param string $environment What WordPress reports.
	 */
	public function test_anywhere_else_it_is_switched_off( string $environment ): void {
		$found = Request::run( 'test-addon', '/', $environment, true );

		$this->assertSame( $environment, $found['environment'], 'The request ran in the environment asked for.' );
		$this->assertTrue( $found['loaded'], 'Its file loaded.' );
		$this->assertSame( array(), $found['commands'], 'It added no command.' );
		$this->assertSame( array( 'admin_notices' ), $found['hooks'], 'It added nothing but its notice.' );
		$this->assertSame( array(), $found['routes'] );
		$this->assertTrue( $found['active'], 'It is still an active plugin.' );
		$this->assertSame( 0, $found['deactivated'], 'It did not deactivate itself.' );
	}

	/**
	 * The environments WordPress knows other than "local".
	 *
	 * @return array<string, array{string}>
	 */
	public static function refused(): array {
		return array(
			'development' => array( 'development' ),
			'staging'     => array( 'staging' ),
			'production'  => array( 'production' ),
		);
	}

	/**
	 * A site that declares no environment type, as most live sites do, is reported as production by
	 * WordPress, and the test addon is switched off there: the guard's main case.
	 */
	public function test_a_site_that_declares_no_environment_is_switched_off(): void {
		$found = Request::run( 'test-addon', '/', null, true );

		$this->assertSame( 'production', $found['environment'], 'WordPress reports production for a site that declares nothing.' );
		$this->assertTrue( $found['loaded'] );
		$this->assertSame( array(), $found['commands'], 'It added no command.' );
		$this->assertSame( array( 'admin_notices' ), $found['hooks'], 'It added nothing but its notice.' );
		$this->assertTrue( $found['active'] );
	}

	/**
	 * On a network, the second site is held to the same guard.
	 */
	public function test_on_the_second_site_it_is_switched_off_in_production(): void {
		$this->second_site();

		$found = Request::run( 'test-addon', '/second/', 'production', true );

		$this->assertSame( array(), $found['commands'] );
		$this->assertSame( array( 'admin_notices' ), $found['hooks'] );
	}
}
