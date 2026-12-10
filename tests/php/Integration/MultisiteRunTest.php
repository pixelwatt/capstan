<?php
/**
 * Tests that the suite runs once on a single site and once on multisite.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Integration;

/**
 * The brief's first rule, and Testing on multisite in capstan-core.md: the suite runs once on a
 * single site and once on multisite, where a second site exists.
 */
final class MultisiteRunTest extends TestCase {

	/**
	 * The run is a network exactly when it was asked to be one, so a multisite run that quietly ran
	 * as a single site would fail here.
	 */
	public function test_the_run_is_a_network_exactly_when_asked(): void {
		$this->assertSame( '1' === getenv( 'WP_MULTISITE' ), is_multisite() );
	}

	/**
	 * The multisite run has a second site, which is a site of its own: its own id, its own table
	 * prefix, and its own options table, which exists.
	 */
	public function test_the_multisite_run_has_a_second_site_of_its_own(): void {
		global $wpdb;
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'This test is for the multisite run.' );
		}
		$second = Sites::second();
		$this->assertNotNull( $second, 'The multisite run added a second site.' );

		$this->assertNotSame( Sites::first(), $second );
		$this->assertInstanceOf( \WP_Site::class, get_site( $second ) );
		$this->assertNotSame( $wpdb->get_blog_prefix( Sites::first() ), $wpdb->get_blog_prefix( $second ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The schema itself.
		$this->assertSame( $wpdb->get_blog_prefix( $second ) . 'options', $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->get_blog_prefix( $second ) . 'options' ) ) );
	}

	/**
	 * Capstan is active on the second site as on the first: its first load needs no extra step.
	 */
	public function test_capstan_is_active_on_the_second_site(): void {
		$second = $this->second_site();
		switch_to_blog( $second );
		$active = is_plugin_active( 'capstan/capstan.php' );
		restore_current_blog();

		$this->assertTrue( $active );
	}

	/**
	 * The run is not an install in progress. While WordPress is installing, get_option() and the
	 * options cache behave as they do on no real request, so a test of a rule about the cache, such
	 * as reload() past a warm cache, could not fail. Adding the second site must leave the run as it
	 * found it.
	 */
	public function test_the_run_is_not_an_install_in_progress(): void {
		$this->assertFalse( wp_installing() );
	}

	/**
	 * The single-site run has no second site.
	 */
	public function test_the_single_site_run_has_no_second_site(): void {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'This test is for the single-site run.' );
		}
		$this->assertNull( Sites::second() );
	}
}
