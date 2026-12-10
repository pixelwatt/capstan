<?php
/**
 * Shows that another request, in CommittingTestCase, is what a second request is.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Integration;

/**
 * A check of the stand-in for a second request, which the tests of the lock, the version and the
 * record of failures depend on. A second request has a cache of its own: if it shared this one's, a
 * write in it would empty this request's cache, and a rule about reading past a warm cache could
 * never fail.
 */
final class AnotherRequestTest extends CommittingTestCase {

	/**
	 * What this request caches, another request does not see, and the reverse.
	 */
	public function test_another_request_has_a_cache_of_its_own(): void {
		wp_cache_set( 'probe', 'first', 'capstan_probe' );

		$seen = $this->as_another_request(
			static function () {
				$seen = wp_cache_get( 'probe', 'capstan_probe' );
				wp_cache_set( 'probe', 'second', 'capstan_probe' );
				wp_cache_delete( 'alloptions', 'options' );
				return $seen;
			}
		);

		$this->assertFalse( $seen );
		$this->assertSame( 'first', wp_cache_get( 'probe', 'capstan_probe' ) );
	}

	/**
	 * Another request keeps its cache for the length of the test, as a real request does.
	 */
	public function test_another_request_keeps_its_cache_between_calls(): void {
		$this->as_another_request( static fn () => wp_cache_set( 'probe', 'kept', 'capstan_probe' ), 'b' );

		$this->assertSame( 'kept', $this->as_another_request( static fn () => wp_cache_get( 'probe', 'capstan_probe' ), 'b' ) );
	}

	/**
	 * After another request, this request's connection and cache are its own again.
	 */
	public function test_this_request_gets_its_connection_and_cache_back(): void {
		global $wpdb, $wp_object_cache;
		$connection = $wpdb;
		$cache      = $wp_object_cache;

		$this->as_another_request( static fn () => null );

		$this->assertSame( $connection, $wpdb );
		$this->assertSame( $cache, $wp_object_cache );
	}
}
