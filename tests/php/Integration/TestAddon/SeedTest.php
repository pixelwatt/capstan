<?php
/**
 * Tests for the seed: the known callers and records a run starts from.
 *
 * @package Capstan
 */

declare( strict_types=1 );

namespace Capstan\Tests\Integration\TestAddon;

use Capstan\TestAddon\Fixtures\Fixtures;
use Capstan\TestAddon\Fixtures\SiteAdmin;
use Capstan\TestAddon\Refused;
use Capstan\TestAddon\Seeder;
use Capstan\Tests\Integration\TestCase;

/**
 * The brief's third and fifth rules: the reset puts the site back to a known set of records before
 * a run, and each later brief adds the callers and records it introduces, to a mechanism this brief
 * builds, with whatever exists so far.
 *
 * Settled before building, on issue 2: no plugin deletes Capstan's records, so the seed is the half
 * of the reset inside WordPress. Part c of the guard: the seed refuses on a site that holds records
 * it did not make. The six callers of contract/tests/README.md include a site admin, which is the
 * one that can exist today.
 */
final class SeedTest extends TestCase {

	/**
	 * The seed makes the site admin, as a WordPress administrator of this site, and says so.
	 */
	public function test_the_seed_makes_the_site_admin(): void {
		$known = ( new Seeder( Fixtures::all() ) )->seed();

		$this->assertArrayHasKey( SiteAdmin::NAME, $known->callers() );
		$user = get_user_by( 'login', $known->callers()[ SiteAdmin::NAME ] );
		$this->assertInstanceOf( \WP_User::class, $user );
		$this->assertTrue( user_can( $user, 'manage_options' ), 'An administrator of this site.' );
		$this->assertContains( 'administrator', $user->roles );
	}

	/**
	 * What the seed made can be read back later, as the contract tests' runner reads it.
	 */
	public function test_what_the_seed_made_is_known_afterwards(): void {
		$made = ( new Seeder( Fixtures::all() ) )->seed();

		$known = Seeder::known();

		$this->assertSame( $made->callers(), $known->callers() );
		$this->assertSame( $made->records(), $known->records() );
	}

	/**
	 * Every fixture's callers are in what the seed made: a fixture added to the list is seeded.
	 */
	public function test_each_fixture_is_seeded(): void {
		$this->assertNotEmpty( Fixtures::all() );
		$known = ( new Seeder( Fixtures::all() ) )->seed();

		foreach ( $known->callers() as $name => $login ) {
			$this->assertInstanceOf( \WP_User::class, get_user_by( 'login', $login ), "The caller $name exists." );
		}
		foreach ( $known->records() as $name => $id ) {
			$this->assertTrue( wp_is_uuid( $id ), "The record $name has a UUID." );
		}
	}

	/**
	 * A site that has been seeded is not seeded again: a second seed refuses, and makes nothing.
	 */
	public function test_a_second_seed_refuses(): void {
		( new Seeder( Fixtures::all() ) )->seed();
		$users = count_users()['total_users'];

		try {
			( new Seeder( Fixtures::all() ) )->seed();
			$this->fail( 'The second seed refused.' );
		} catch ( Refused $refused ) {
			$this->assertNotSame( '', $refused->getMessage() );
		}
		$this->assertSame( $users, count_users()['total_users'] );
	}

	/**
	 * A site that holds a record the seed would make, which the seed did not make, is refused, and
	 * the record is left as it was.
	 */
	public function test_a_site_holding_records_the_seed_did_not_make_is_refused(): void {
		$probe = ( new Seeder( Fixtures::all() ) )->seed();
		$login = $probe->callers()[ SiteAdmin::NAME ];
		$this->rollback_and_start_again();
		$theirs = self::factory()->user->create(
			array(
				'user_login' => $login,
				'role'       => 'subscriber',
			)
		);

		try {
			( new Seeder( Fixtures::all() ) )->seed();
			$this->fail( 'The seed refused.' );
		} catch ( Refused $refused ) {
			$this->assertNotSame( '', $refused->getMessage() );
		}
		$user = get_user_by( 'id', $theirs );
		$this->assertInstanceOf( \WP_User::class, $user );
		$this->assertSame( array( 'subscriber' ), $user->roles, 'The user it did not make is left alone.' );
		$this->expectException( Refused::class );
		Seeder::known();
	}

	/**
	 * Before any seed, there is nothing known.
	 */
	public function test_nothing_is_known_before_a_seed(): void {
		$this->expectException( Refused::class );
		Seeder::known();
	}

	/**
	 * Undoes what the test has written so far, and starts a new transaction.
	 */
	private function rollback_and_start_again(): void {
		global $wpdb;
		$wpdb->query( 'ROLLBACK' );
		self::flush_cache();
		$this->start_transaction();
	}
}
