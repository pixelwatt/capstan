<?php
/**
 * Shows that the integration suite runs at all.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Integration;

/**
 * Shows that the integration suite runs at all: WordPress is loaded with the four plugins, and the
 * second site and the second request are there to be used.
 *
 * The session that built the harness wrote this to see it run. The tests of the harness's rules are
 * the test writer's.
 */
final class HarnessRunsTest extends CommittingTestCase {

	/**
	 * WordPress loaded the four plugins.
	 */
	public function test_wordpress_loaded_the_four_plugins(): void {
		$this->assertTrue( function_exists( 'capstan' ) );
		foreach ( array( 'capstan/capstan.php', 'helm/helm.php', 'capstan-events/capstan-events.php', 'capstan-test-addon/capstan-test-addon.php' ) as $plugin ) {
			$this->assertTrue( is_plugin_active( $plugin ), $plugin );
		}
	}

	/**
	 * The multisite run has a second site, and the single-site run has none.
	 */
	public function test_the_multisite_run_has_a_second_site(): void {
		$this->assertSame( is_multisite(), null !== Sites::second() );
		if ( is_multisite() ) {
			$this->assertSame( Sites::SECOND_PATH, get_site( $this->second_site() )->path ?? null );
		}
	}

	/**
	 * Another request, on its own connection, reads what this one committed.
	 */
	public function test_another_request_reads_what_this_one_committed(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The row itself, on each connection.
		$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s)', $wpdb->options, 'capstan_harness_runs', 'committed', 'off' ) );

		$seen = $this->as_another_request(
			static function () use ( $wpdb ): ?string {
				$other = $GLOBALS['wpdb'];
				self::assertNotSame( $wpdb, $other );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The row itself, on each connection.
				return $other->get_var( $other->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $other->options, 'capstan_harness_runs' ) );
			}
		);

		$this->assertSame( 'committed', $seen );
	}
}
