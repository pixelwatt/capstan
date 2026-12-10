<?php
/**
 * Tests for two seeds started together, and a seed on a site that is not local.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Integration\TestAddon;

use Capstan\TestAddon\Fixtures\Fixtures;
use Capstan\TestAddon\Refused;
use Capstan\TestAddon\Seeder;
use Capstan\Tests\Integration\CommittingTestCase;
use Capstan\Tests\Integration\Support\Between;
use Capstan\Tests\Integration\Support\Request;

/**
 * Settled before building, on issue 2, part c of the guard: the seed adds only to a site that holds
 * none of the records it makes, so of two seeds started together, one gets the site. And the test
 * addon runs only where WordPress reports "local", so a seed anywhere else makes nothing.
 *
 * These commit, so each removes the users a seed made.
 */
final class SeedTogetherTest extends CommittingTestCase {

	/**
	 * The seed's mark on a site.
	 */
	private const MARK = 'capstan_test_addon_seed';

	/**
	 * The logins that existed before the test.
	 *
	 * @var list<string>
	 */
	private array $logins = array();

	/**
	 * Remembers the users before the test.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->logins = $this->logins();
	}

	/**
	 * Removes the users the test made.
	 */
	public function tear_down(): void {
		foreach ( array_diff( $this->logins(), $this->logins ) as $login ) {
			$user = get_user_by( 'login', $login );
			if ( $user instanceof \WP_User ) {
				if ( is_multisite() ) {
					require_once ABSPATH . 'wp-admin/includes/ms.php';
					wpmu_delete_user( $user->ID );
				} else {
					require_once ABSPATH . 'wp-admin/includes/user.php';
					wp_delete_user( $user->ID );
				}
			}
		}
		parent::tear_down();
	}

	/**
	 * Every login on the network, read from the database.
	 *
	 * @return list<string>
	 */
	private function logins(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Past the cache, which other requests do not share.
		return array_values( array_map( 'strval', $wpdb->get_col( "SELECT user_login FROM {$wpdb->users}" ) ) );
	}

	/**
	 * Seeds in a named request.
	 *
	 * @param string $request The request.
	 * @return string|null Null when it seeded, or the refusal.
	 */
	private function seed_in( string $request ): ?string {
		return $this->as_another_request(
			static function (): ?string {
				try {
					( new Seeder( Fixtures::all() ) )->seed();
					return null;
				} catch ( Refused $refused ) {
					return $refused->getMessage();
				}
			},
			$request
		);
	}

	/**
	 * Two seeds started together, each finding the site unseeded before the other marks it: one
	 * seeds, and the other refuses.
	 */
	public function test_of_two_seeds_started_together_one_gets_the_site(): void {
		$a       = 'not run';
		$between = new Between(
			self::MARK,
			function () use ( &$a ): void {
				$a = $this->seed_in( 'a' );
			}
		);
		try {
			$b = $this->seed_in( 'b' );
		} finally {
			$between->stop();
		}

		$this->assertTrue( $between->ran, 'Seed a ran between b\'s check and its mark.' );
		$this->assertNull( $a, 'Seed a got the site.' );
		$this->assertNotNull( $b, 'Seed b refused.' );
		$known = $this->as_another_request( static fn () => Seeder::known(), 'after' );
		$this->assertArrayHasKey( 'site_admin', $known->callers(), 'What seed a made is still what the site knows: seed b wrote nothing over it.' );
	}

	/**
	 * Where WordPress does not report "local", the seed refuses and makes nothing, whatever calls it.
	 *
	 * @dataProvider refused
	 * @param string $environment What WordPress reports.
	 */
	public function test_a_seed_where_the_site_is_not_local_makes_nothing( string $environment ): void {
		$found = Request::run( 'seed', '/', $environment );

		$this->assertNotNull( $found['refused'], 'The seed refused.' );
		$this->assertSame( $this->logins, $this->logins(), 'No user was made.' );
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
	 * A site that declares no environment type is not local, so the seed refuses and makes nothing.
	 */
	public function test_a_seed_where_the_site_declares_no_environment_makes_nothing(): void {
		$found = Request::run( 'seed', '/', null );

		$this->assertNotNull( $found['refused'], 'The seed refused.' );
		$this->assertSame( $this->logins, $this->logins(), 'No user was made.' );
	}

	/**
	 * The same request seeds where the site is local, so the refusal above is the environment's.
	 */
	public function test_a_seed_where_the_site_is_local_makes_the_callers(): void {
		$found = Request::run( 'seed', '/', 'local' );

		$this->assertNull( $found['refused'] );
		$this->assertNotEmpty( array_diff( $this->logins(), $this->logins ) );
	}
}
